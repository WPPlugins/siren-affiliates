<?php

namespace Siren\WordPress\Extensions\LifterLMS\Services;

use Siren\Collaborators\Core\Services\CollaboratorDisplayName;
use LLMS_Coupon;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolveUrls;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Engagements\Core\Services\CouponAliasType;
use Siren\Engagements\Core\Services\CouponCodeBinding;
use Siren\WordPress\Extensions\Core\Services\CollaboratorSelect2EnqueueService;
use Siren\WordPress\Integration\Services\CollaboratorPickerHelp;
use WP_Post;

/**
 * The "Assign To Collaborator" tab on a LifterLMS coupon.
 *
 * The coupon's code is bound as a LifterLMS code, `coupon@source:llms`
 * ({@see CouponCodeBinding}), the same row Siren Cloud's Coupon codes screen
 * shows for a connected site. The tab:
 *
 *  - binds the code to the collaborator chosen, replacing whoever held it,
 *  - clears it when the choice is emptied,
 *  - follows the coupon when its code is renamed, from any screen,
 *  - frees the code when the coupon is deleted for good.
 *
 * A trashed coupon keeps its binding, so restoring it restores the credit.
 */
class CouponAdminService
{
    /** The LifterLMS coupon post type. */
    public const POST_TYPE = 'llms_coupon';

    /** The tab's collaborator field. */
    public const FIELD = 'siren-coupon-collaborator';

    /** @var array<int, string> The code each coupon had before the save that renamed it, by post id. */
    protected array $renamedFrom = [];

    public function __construct(
        protected CanResolveUrls $urlResolver,
        protected CouponCodeBinding $bindings,
        protected LoggerStrategy $logger,
        protected CollaboratorSelect2EnqueueService $collaboratorSelect2,
        protected ?CollaboratorPickerHelp $pickerHelp = null
    )
    {
    }

    protected function setupFields($fields)
    {
        $coupon = new LLMS_Coupon(get_the_ID());
        $collaborator = $this->holderOf((string) $coupon->title);

        // The empty choice lets the merchant clear the code.
        $value = ['' => ''];

        if ($collaborator !== null) {
            $value[$collaborator->getId()] = CollaboratorDisplayName::forMerchant($collaborator) . ' (' . $collaborator->getId() . ')';
        }

        $desc = 'Any program that uses coupons will award the specified collaborator when this is used at checkout. Clear the choice to stop crediting anyone.';
        $note = $this->pickerHelp?->note() ?? '';
        $data = [
            'siren-collaborator-select2' => '',
            'allow-clear' => 'true',
            'placeholder' => "Choose a Collaborator...",
        ];

        if ($note !== '') {
            // What a search that finds no one says.
            $data['siren-empty-note'] = $note;
        }

        $fields[] = [
            'title' => '<span class="siren-collaborator">Assign To Collaborator</span>',
            'fields' => [
                [
                    'type' => 'select',
                    'label' => 'Collaborator',
                    'desc' => $note === '' ? $desc : $desc . ' ' . $note,
                    'id' => self::FIELD,
                    'class' => 'input-full llms-select2',
                    'selected' => $collaborator ? $collaborator->getId() : '',
                    'value' => $value,
                    'data_attributes' => $data,
                ]
            ]
        ];

        return $fields;
    }

    /**
     * The collaborator the coupon's code credits, or null for none, or when
     * it cannot be read.
     */
    protected function holderOf(string $code): ?Collaborator
    {
        if (trim($code) === '') {
            return null;
        }

        try {
            return $this->bindings->holderOf(CouponAliasType::LIFTERLMS, $code);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return null;
        }
    }

    protected function enqueueScripts()
    {
        $screen = get_current_screen();

        if (isset($screen->id) && $screen->id === self::POST_TYPE) {
            $this->collaboratorSelect2->enqueue();

            $svg = $this->urlResolver->getUrl('llms::public/assets/icon-auto.svg');

            wp_register_style(
                'siren_collaborator_data_tab_styles',
                $this->urlResolver->getUrl('llms::public/coupon-styles.css'),
                array(),
                '1.0.0'
            );
            wp_add_inline_style('siren_collaborator_data_tab_styles', "
            .llms-nav-link>.siren-collaborator:before {
                    background-image: url('" . esc_url($svg) . "')!important;
                }
            ");
            wp_enqueue_style('siren_collaborator_data_tab_styles');
        }
    }

    protected function handleSave($postId)
    {
        // Verify the request origin before reading any other input.
        $nonce = isset($_POST['_wpnonce'])
            ? sanitize_text_field(wp_unslash($_POST['_wpnonce']))
            : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'update-post_' . $postId)) {
            return;
        }

        if (!current_user_can('edit_post', $postId)) {
            return;
        }

        $chosen = $this->postedCollaborator();

        // The tab was not on the form, so nothing was chosen.
        if ($chosen === null) {
            return;
        }

        $this->syncCouponAlias((string) (new LLMS_Coupon($postId))->title, $chosen === '' ? null : absint($chosen), $this->renamedFrom[(int) $postId] ?? null);
        unset($this->renamedFrom[(int) $postId]);
    }

    /**
     * The collaborator the tab posted: an id, an empty string when the choice
     * was emptied, or null when the tab was not on the form.
     */
    protected function postedCollaborator(): ?string
    {
        if (!isset($_POST[self::FIELD])) {
            return null;
        }

        $value = sanitize_text_field(wp_unslash($_POST[self::FIELD]));

        return ctype_digit($value) ? $value : '';
    }

    /**
     * Points the code at a collaborator, or clears it, through the binding
     * every coupon panel shares.
     */
    protected function syncCouponAlias(string $code, ?int $collaboratorId, ?string $oldCode = null): void
    {
        try {
            $this->bindings->bind(CouponAliasType::LIFTERLMS, $code, $collaboratorId, $oldCode);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Moves the binding with a coupon whose code changed, whichever screen
     * renamed it. The tab's own save, which runs after, then applies the
     * choice made there.
     */
    protected function handleRename(int $postId, mixed $after, mixed $before): void
    {
        if (!$after instanceof WP_Post || !$before instanceof WP_Post || $after->post_type !== self::POST_TYPE) {
            return;
        }

        $old = CouponAliasType::normalize((string) $before->post_title);
        $new = CouponAliasType::normalize((string) $after->post_title);

        if ($old === '' || $old === $new) {
            return;
        }

        $this->renamedFrom[$postId] = $old;
        $holder = $this->holderOf($old);

        if ($holder !== null) {
            $this->syncCouponAlias($new, $holder->getId(), $old);
        }
    }

    /**
     * Frees the code of a coupon deleted for good.
     */
    protected function handleDelete(int $postId, mixed $post): void
    {
        if (!$post instanceof WP_Post || $post->post_type !== self::POST_TYPE || trim((string) $post->post_title) === '') {
            return;
        }

        try {
            $this->bindings->release(CouponAliasType::LIFTERLMS, (string) $post->post_title);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    public function init()
    {
        add_filter('llms_metabox_fields_lifterlms_coupon', fn($fields) => $this->setupFields($fields));
        add_action('admin_enqueue_scripts', fn() => $this->enqueueScripts());
        add_action('post_updated', fn($postId, $after, $before) => $this->handleRename((int) $postId, $after, $before), 10, 3);
        add_action('save_post_llms_coupon', fn($postId) => $this->handleSave($postId));
        add_action('before_delete_post', fn($postId, $post = null) => $this->handleDelete((int) $postId, $post), 10, 2);
    }
}
