<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Engagements\Core\Services\CouponAliasType;
use Siren\Engagements\Core\Services\CouponCodeBinding;
use Siren\WordPress\Integration\Services\CollaboratorPickerHelp;
use Siren\WordPress\Integration\Traits\ProvidesAdminFormAllowedHtml;
use WC_Coupon;
use WP_Post;

/**
 * The "Assign To Collaborator" tab on a WooCommerce coupon.
 *
 * The coupon's code is bound as a WooCommerce code, `coupon@source:wc`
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
    use ProvidesAdminFormAllowedHtml;

    /** The WooCommerce coupon post type. */
    public const POST_TYPE = 'shop_coupon';

    /** The tab's collaborator field. */
    public const FIELD = 'siren-coupon-collaborator';

    /** @var array<int, string> The code each coupon had before the save that renamed it, by post id. */
    protected array $renamedFrom = [];

    public function __construct(
        protected CanResolvePaths $pathResolver,
        protected AdminEnqueueService $scripts,
        protected CanRender $render,
        protected CouponCodeBinding $bindings,
        protected LoggerStrategy $logger,
        protected ?CollaboratorPickerHelp $pickerHelp = null
    ) {
    }

    protected function setupTab($tabs)
    {
        $tabs['siren_collaborator_data'] = [
            'label' => 'Assign To Collaborator',
            'target' => 'siren_collaborator_data',
            'class' => [],
        ];
        return $tabs;
    }

    protected function render($coupon)
    {
        echo wp_kses(
            $this->render->render($this->pathResolver->getPath('wc::public/coupons/admin'), [
                'coupon' => $coupon,
                'collaborator' => ($code = $this->codeOf($coupon)) === null ? null : $this->holderOf($code),
                'pickerNote' => $this->pickerHelp?->note() ?? '',
            ]),
            $this->getAdminFormAllowedHtml()
        );
    }

    /**
     * A WooCommerce coupon's code, or null for anything else.
     */
    protected function codeOf(mixed $coupon): ?string
    {
        return $coupon instanceof WC_Coupon ? (string) $coupon->get_code() : null;
    }

    /**
     * The collaborator the coupon's code credits, or null for none, or when
     * it cannot be read.
     */
    protected function holderOf(string $code): ?Collaborator
    {
        try {
            return $this->bindings->holderOf(CouponAliasType::WOOCOMMERCE, $code);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return null;
        }
    }

    protected function enqueueScripts()
    {
        $screen = get_current_screen();

        if (isset($screen->id) && $screen->id === self::POST_TYPE) {
            $this->scripts->enqueueAdminScripts();
        }
    }

    protected function handleSave($postId, $coupon)
    {
        // Verify the request origin before reading any other input.
        $nonce = isset($_POST['siren_assign_wc_coupon_collaborator_nonce'])
            ? sanitize_text_field(wp_unslash($_POST['siren_assign_wc_coupon_collaborator_nonce']))
            : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'siren_assign_wc_coupon_collaborator')) {
            return;
        }

        $code = $this->codeOf($coupon);

        if ($code === null) {
            return;
        }

        if (!current_user_can('edit_post', (int) $postId)) {
            return;
        }

        $chosen = $this->postedCollaborator();

        // The tab was not on the form, so nothing was chosen.
        if ($chosen === null) {
            return;
        }

        $this->syncCouponAlias($code, $chosen === '' ? null : absint($chosen), $this->renamedFrom[(int) $postId] ?? null);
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
            $this->bindings->bind(CouponAliasType::WOOCOMMERCE, $code, $collaboratorId, $oldCode);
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
            $this->bindings->release(CouponAliasType::WOOCOMMERCE, (string) $post->post_title);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    public function init()
    {
        add_filter('woocommerce_coupon_data_tabs', fn($tabs) => $this->setupTab($tabs));
        add_action('woocommerce_coupon_data_panels', fn($id, $coupon) => $this->render($coupon), 10, 2);
        add_action('admin_enqueue_scripts', fn() => $this->enqueueScripts());
        add_action('post_updated', fn($postId, $after, $before) => $this->handleRename((int) $postId, $after, $before), 10, 3);
        add_action('woocommerce_coupon_options_save', fn($postId, $coupon) => $this->handleSave($postId, $coupon), 10, 2);
        add_action('before_delete_post', fn($postId, $post = null) => $this->handleDelete((int) $postId, $post), 10, 2);
    }
}
