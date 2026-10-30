<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Services;

use NorthCommerce\Models\CouponModel;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Engagements\Core\Services\CouponAliasType;
use Siren\Engagements\Core\Services\CouponCodeBinding;
use Siren\WordPress\Integration\Services\CollaboratorPickerHelp;
use Siren\WordPress\Integration\Traits\ProvidesAdminFormAllowedHtml;

/**
 * The "Assign To Collaborator" card on a North Commerce coupon.
 *
 * The coupon's code is bound as a North Commerce code, `coupon@source:nc`
 * ({@see CouponCodeBinding}), the same row Siren Cloud's Coupon codes screen
 * shows for a connected site. The card binds the code to the collaborator
 * chosen, clears it when the choice is emptied, follows the coupon when its
 * code is renamed, and frees the code when the coupon is deleted.
 */
class CouponAdminService
{
    use ProvidesAdminFormAllowedHtml;

    /** The card's collaborator field, as North Commerce posts it. */
    public const FIELD = 'siren_coupon_collaborator';

    /**
     * @var int|null The collaborator the create request chose, or null for none.
     */
    public ?int $requestedCollaboratorId = null;

    /**
     * @var string $couponCodeToDelete The coupon code to be deleted.
     */
    public string $couponCodeToDelete = '';

    /**
     * @var bool Whether the update request carried the card's field at all.
     */
    protected bool $collaboratorPosted = false;

    /**
     * @var string $oldCouponCode The original code of the coupon being updated.
     */
    protected string $oldCouponCode = '';

    /**
     * @var string $newCouponCode The new code of the coupon being updated.
     */
    protected string $newCouponCode = '';

    public function __construct(
      protected AdminEnqueueService $scripts,
      protected CanRender $render,
      protected CouponCodeBinding $bindings,
      protected LoggerStrategy $logger,
      protected CanResolvePaths $pathResolver,
      protected ?CollaboratorPickerHelp $pickerHelp = null
    ) {
    }

    /**
     * Renders the specified template.
     *
     * @param string $templatePath The path to the template.
     * @param string $root         The root context.
     * @param string $hookName     The name of the hook triggering the render.
     * @param array  $templateVars Variables to be passed to the template.
     *
     * @return void
     */
    protected function render($templatePath, $root, $hookName, $templateVars) : void
    {
        if ($root === 'admin' && $hookName === 'coupon_single_name_template') {
            $code = (string) (Arr::get((array) $templateVars, 'coupon_name') ?? '');
            $collaborator = null;

            if ($code !== '') {
                try {
                    $collaborator = $this->bindings->holderOf(CouponAliasType::NORTH_COMMERCE, $code);
                } catch (DatastoreErrorException $e) {
                    $this->logger->logException($e);
                }
            }

            echo wp_kses(
                $this->render->render($this->pathResolver->getPath('nc::public/coupons/admin'), [
                  'couponData' => $templateVars,
                  'collaborator' => $collaborator,
                  'pickerNote' => $this->pickerHelp?->note() ?? '',
                ]),
                $this->getAdminFormAllowedHtml()
            );
        }
    }

    /**
     * The collaborator a request chose: an id, 0 when the choice was emptied,
     * or null when the request did not carry the field.
     *
     * @param array<string, mixed> $data
     */
    protected static function chosenCollaborator(array $data): ?int
    {
        if (!array_key_exists(self::FIELD, $data)) {
            return null;
        }

        $value = $data[self::FIELD];

        return is_numeric($value) && (int) $value > 0 ? (int) $value : 0;
    }

    /**
     * Handles coupon data before it is saved.
     *
     * @param \WP_REST_Request $request The incoming REST request.
     *
     * @return void
     */
    protected function handleBeforeSave($request) : void
    {
        $this->requestedCollaboratorId = null;

        // North Commerce's coupon REST route authenticates via the core
        // X-WP-Nonce; gate the collaborator assignment on capability as well.
        if (!current_user_can('manage_options')) {
            return;
        }

        $chosen = self::chosenCollaborator((array) $request->get_json_params());
        $this->requestedCollaboratorId = $chosen === 0 ? null : $chosen;
    }

    /**
     * Binds a new coupon's code to the collaborator the request chose.
     *
     * @param array $couponData The data of the coupon being saved.
     *
     * @return void
     */
    protected function handleSave(array $couponData) : void
    {
        $code = (string) (Arr::get($couponData, 'name') ?? '');

        if ($code !== '' && $this->requestedCollaboratorId) {
            $this->sync($code, $this->requestedCollaboratorId);
        }

        $this->requestedCollaboratorId = null;
    }

    /**
     * Prepares coupon data before updating.
     *
     * @param \WP_REST_Request $request The incoming REST request.
     *
     * @return void
     */
    protected function handleBeforeUpdate($request) : void
    {
        $this->oldCouponCode = '';
        $this->newCouponCode = '';
        $this->collaboratorPosted = false;
        $this->requestedCollaboratorId = null;

        // See handleBeforeSave — capability gate on top of NC's REST auth.
        if (!current_user_can('manage_options')) {
            return;
        }

        $data = (array) $request->get_json_params();
        $chosen = self::chosenCollaborator($data);

        $this->collaboratorPosted = $chosen !== null;
        $this->requestedCollaboratorId = $chosen ?: null;
        $this->newCouponCode = (string) (Arr::get($data, 'coupon_name') ?? '');

        $coupon = new CouponModel();
        $this->oldCouponCode = (string) (Arr::get((array) $coupon->get_by_id(Arr::get($data, 'coupon_id')), 'name') ?? '');
    }

    /**
     * Applies the card's choice to the coupon's code, and follows a rename.
     * A request without the card's field keeps whoever held the code.
     *
     * @return void
     */
    protected function handleUpdate() : void
    {
        $new = $this->newCouponCode !== '' ? $this->newCouponCode : $this->oldCouponCode;

        if ($new === '') {
            return;
        }

        if ($this->collaboratorPosted) {
            $this->sync($new, $this->requestedCollaboratorId, $this->oldCouponCode);
        } elseif ($this->oldCouponCode !== '' && CouponAliasType::normalize($this->oldCouponCode) !== CouponAliasType::normalize($new)) {
            try {
                $holder = $this->bindings->holderOf(CouponAliasType::NORTH_COMMERCE, $this->oldCouponCode);
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);

                return;
            }

            if ($holder !== null) {
                $this->sync($new, $holder->getId(), $this->oldCouponCode);
            }
        }

        $this->oldCouponCode = '';
        $this->newCouponCode = '';
        $this->collaboratorPosted = false;
        $this->requestedCollaboratorId = null;
    }

    /**
     * Prepares coupon data for deletion.
     *
     * @param int|string $couponId The ID of the coupon to be deleted.
     *
     * @return void
     */
    protected function handleBeforeDelete($couponId) : void
    {
        $couponModel = new CouponModel;
        $couponData = $couponModel->get_by_id($couponId);

        $this->couponCodeToDelete = empty($couponData) ? '' : (string) (Arr::get((array) $couponData, 'name') ?? '');
    }

    /**
     * Frees the deleted coupon's code.
     *
     * @param int|string $couponId The ID of the coupon being deleted.
     *
     * @return void
     */
    protected function handleDelete($couponId) : void
    {
        if ($this->couponCodeToDelete !== '') {
            $this->sync($this->couponCodeToDelete, null);
        }

        $this->couponCodeToDelete = '';
    }

    /**
     * Points the code at a collaborator, or clears it, through the binding
     * every coupon panel shares.
     */
    protected function sync(string $code, ?int $collaboratorId, ?string $oldCode = null) : void
    {
        try {
            $this->bindings->bind(CouponAliasType::NORTH_COMMERCE, $code, $collaboratorId, $oldCode);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Enqueues admin scripts for the coupons page.
     *
     * @return void
     */
    protected function enqueueScripts() : void
    {
        $screen = get_current_screen();

        // Load scripts only on the NorthCommerce Coupon's page.
        if (isset($screen->id) && $screen->id === 'north-commerce_page_north-commerce-coupons') {
            $this->scripts->enqueueAdminScripts();
        }
    }

    /**
     * Initializes hooks and actions.
     *
     * @return void
     */
    public function init() : void
    {
        add_action('admin_enqueue_scripts', fn() => $this->enqueueScripts());

        add_action(
          'nc_after_template',
          fn($templatePath, $root, $hookName, $templateVars) => $this->render(
            $templatePath,
            $root,
            $hookName,
            $templateVars
          ),
          10,
          4
        );

        add_action('north-commerce/coupon/create/before', fn($requestData) => $this->handleBeforeSave($requestData));
        add_action('north-commerce/coupon/create/success', fn($couponData) => $this->handleSave((array) $couponData));

        add_action('north-commerce/coupon/update/before', fn($requestData) => $this->handleBeforeUpdate($requestData));
        add_action('north-commerce/coupon/update/success', fn() => $this->handleUpdate());

        add_action('north-commerce/coupon/delete/before', fn($couponId) => $this->handleBeforeDelete($couponId));
        add_action('north-commerce/coupon/delete/success', fn($couponId) => $this->handleDelete($couponId));
    }
}
