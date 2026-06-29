<?php

namespace Siren\WordPress\Extensions\EDD\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Collaborators\Core\Datastores\Collaborator\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\WordPress\Integration\Traits\ProvidesAdminFormAllowedHtml;

/**
 * Class CouponAdminService
 *
 * Handles admin operations for EDD coupons (discounts), including rendering,
 * creating, updating, and deleting the coupon → collaborator alias.
 *
 * EDD 3.0 rewrote the discount editor. The legacy `edd_add_discount_form_*`,
 * `edd_edit_discount_form_before_start` and `edd_adjustment_added/updated`
 * hooks this used to rely on no longer exist; the discounts admin is now a
 * single shared add/edit form. This service binds to the EDD 3.x hooks:
 *
 *  - render: `edd_edit_discount_form_top` (fires for add AND edit)
 *  - create: `edd_post_insert_discount`
 *  - update: `edd_pre_update_discount` (capture old code) + `edd_post_update_discount`
 *  - delete: `edd_pre_delete_discount` (capture code) + `edd_post_delete_discount`
 *    (the delete hooks are unchanged from EDD 2.x; only render/create/update moved)
 *
 * Unlike the WooCommerce/product sibling services, an empty collaborator
 * selection here clears the alias ("unassign") rather than being a no-op,
 * since the EDD 3.x field carries an explicit empty option.
 */
class CouponAdminService
{
    use ProvidesAdminFormAllowedHtml;

    /**
     * Code of the discount captured immediately before a delete, so the
     * matching alias can be removed in {@see self::handleDiscountDelete()}.
     */
    protected string $discountCodeToBeDeleted = '';

    /**
     * ID of the discount captured immediately before a delete.
     */
    protected int $discountIdToBeDeleted = 0;

    /**
     * Code of the discount captured immediately before an update, so a renamed
     * coupon's stale alias can be cleaned up in {@see self::syncCouponAlias()}.
     */
    protected ?string $oldDiscountCode = null;

    /**
     * ID the {@see self::$oldDiscountCode} was captured for, so the update path
     * only trusts it when the matching post-update hook fires — mirroring the
     * id guard on the delete path.
     */
    protected int $oldDiscountId = 0;

    public function __construct(
      protected AdminEnqueueService $scripts,
      protected CanRender $render,
      protected CollaboratorDatastore $collaborators,
      protected CollaboratorAliasesDatastore $aliases,
      protected LoggerStrategy $logger,
      protected CanResolvePaths $pathResolver
    ) {
    }

    /**
     * Renders the coupon collaborator field on the shared add/edit discount form.
     *
     * Bound to `edd_edit_discount_form_top`, which fires for both the add form
     * (where `$discount` is a blank EDD_Discount with an empty code) and the
     * edit form.
     *
     * @param int|null           $discountId The ID of the discount being rendered (null when adding).
     * @param \EDD_Discount|null  $discount   The EDD discount object (blank when adding).
     *
     * @return void
     */
    protected function render(?int $discountId, ?\EDD_Discount $discount) : void
    {
        $code = '';
        if ($discount instanceof \EDD_Discount) {
            $code = (string) $discount->code;
        }

        echo wp_kses(
            $this->render->render($this->pathResolver->getPath('edd::public/coupons/admin'), [
              'couponCode' => $code,
            ]),
            $this->getAdminFormAllowedHtml()
        );
    }

    /**
     * Reads the request that saved a discount and hands the alias work off to
     * {@see self::syncCouponAlias()}.
     *
     * The coupon code is read from the saved discount itself (rather than the
     * raw hook args) so the behaviour is independent of EDD's internal arg
     * shape.
     *
     * @param int         $discountId The discount ID.
     * @param string|null $oldCode    The previous coupon code, when updating (optional).
     *
     * @return void
     */
    protected function handleSave(int $discountId, ?string $oldCode = null) : void
    {
        // Verify the request origin before reading any other input.
        $nonce = isset($_POST['siren_assign_edd_coupon_collaborator_nonce'])
            ? sanitize_text_field(wp_unslash($_POST['siren_assign_edd_coupon_collaborator_nonce']))
            : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'siren_assign_edd_coupon_collaborator')) {
            return;
        }

        if (!current_user_can('manage_shop_discounts')) {
            return;
        }

        $discount = edd_get_discount($discountId);
        if (!$discount instanceof \EDD_Discount || empty($discount->code)) {
            return;
        }

        $submitted = filter_input(INPUT_POST, 'edd_siren_coupon_collaborator', FILTER_SANITIZE_NUMBER_INT);
        // An empty selection means "unassign"; a non-empty value is a candidate
        // collaborator id whose existence syncCouponAlias() verifies.
        $collaboratorId = ($submitted === null || $submitted === false || $submitted === '')
            ? null
            : absint($submitted);

        $this->syncCouponAlias((string) $discount->code, $collaboratorId, $oldCode);
    }

    /**
     * Points the alias for a coupon code at a collaborator (or clears it).
     *
     * Datastore-only — it touches no WordPress or EDD APIs — so the create /
     * rename-cleanup / unassign / invalid-id behaviours can be unit-tested in
     * isolation, and every alias mutation funnels through this one seam.
     *
     *  - A valid `$collaboratorId` replaces the alias (deleting any prior code
     *    first, so a renamed coupon does not leave a stale alias behind).
     *  - A null `$collaboratorId` clears the alias ("unassign").
     *  - A non-null but unknown `$collaboratorId` is left untouched, so a
     *    lookup miss never silently wipes a previously-valid mapping.
     *
     * @param string      $code           The (current) coupon code.
     * @param int|null    $collaboratorId The selected collaborator id, or null to unassign.
     * @param string|null $oldCode        The previous coupon code, when renamed (optional).
     *
     * @return void
     */
    protected function syncCouponAlias(string $code, ?int $collaboratorId, ?string $oldCode = null) : void
    {
        // Resolve the collaborator before any destructive write: an unknown id
        // must leave the existing alias intact rather than clear it.
        $collaborator = null;
        if ($collaboratorId !== null) {
            try {
                $collaborator = $this->collaborators->find($collaboratorId);
            } catch (RecordNotFoundException $e) {
                return;
            }
        }

        try {
            $codes = array_values(array_unique(array_filter([strtoupper($code), strtoupper((string) $oldCode)])));
            $this->aliases->deleteWhere([
              ['column' => 'code', 'operator' => 'IN', 'value' => $codes],
              ['column' => 'type', 'operator' => '=', 'value' => 'coupon'],
            ]);

            if ($collaborator !== null) {
                $this->aliases->create([
                  'code'           => strtoupper($code),
                  'type'           => 'coupon',
                  'collaboratorId' => $collaborator->getId(),
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Captures the discount's current code before an update is written, so a
     * renamed coupon's stale alias can be removed once the update completes.
     *
     * @param int $discountId The discount ID being updated.
     *
     * @return void
     */
    protected function handleBeforeDiscountUpdate(int $discountId) : void
    {
        $discount = edd_get_discount($discountId);
        $this->oldDiscountCode = $discount instanceof \EDD_Discount ? (string) $discount->code : null;
        $this->oldDiscountId = $discountId;
    }

    /**
     * Handles collaborator alias persistence when a discount is updated.
     *
     * Only trusts the captured old code when it belongs to the discount being
     * saved, so a skipped pre-update hook can't apply a stale rename cleanup.
     *
     * @param int $discountId The discount ID.
     *
     * @return void
     */
    protected function handleDiscountUpdate(int $discountId) : void
    {
        $oldCode = $this->oldDiscountId === $discountId ? $this->oldDiscountCode : null;
        $this->handleSave($discountId, $oldCode);
        $this->oldDiscountCode = null;
        $this->oldDiscountId = 0;
    }

    /**
     * Handles collaborator alias persistence when a discount is created.
     *
     * @param int $discountId The discount ID.
     *
     * @return void
     */
    protected function handleDiscountCreate(int $discountId) : void
    {
        $this->handleSave($discountId);
    }

    /**
     * Removes the alias associated with a deleted discount.
     *
     * @param int $discountId The ID of the discount that was deleted.
     *
     * @return void
     */
    protected function handleDiscountDelete(int $discountId) : void
    {
        if (empty($discountId) || $this->discountIdToBeDeleted !== $discountId) {
            return;
        }

        // Funnel the removal through the same seam every other alias mutation
        // uses; a null collaborator clears the alias for the captured code.
        if ($this->discountCodeToBeDeleted !== '') {
            $this->syncCouponAlias($this->discountCodeToBeDeleted, null);
        }

        $this->discountIdToBeDeleted = 0;
        $this->discountCodeToBeDeleted = '';
    }

    /**
     * Captures the discount's ID and code before it is deleted, so the matching
     * alias can be removed in {@see self::handleDiscountDelete()} (which only receives
     * the ID after the discount is already gone).
     *
     * @param int $discountId The ID of the discount about to be deleted.
     *
     * @return void
     */
    protected function handleBeforeDiscountDeleted(int $discountId) : void
    {
        if (empty($discountId)) {
            return;
        }

        $discount = edd_get_discount($discountId);

        $this->discountIdToBeDeleted = $discountId;
        $this->discountCodeToBeDeleted = $discount instanceof \EDD_Discount ? (string) $discount->code : '';
    }

    /**
     * Enqueues styles and scripts on the discount admin page.
     *
     * @return void
     */
    protected function enqueueScripts() : void
    {
        $screen = get_current_screen();

        if (isset($screen->id) && $screen->id === 'download_page_edd-discounts') {
            // Load styles & scripts only on the discounts page.
            $this->scripts->enqueueAdminScripts();
        }
    }

    /**
     * Initializes hooks for managing collaborator data on the discount page.
     *
     * @return void
     */
    public function init() : void
    {
        // Render the collaborator dropdown on the shared add/edit discount form.
        // `edd_edit_discount_form_top` fires unconditionally for both add and
        // edit (the add form passes a null id and a blank EDD_Discount).
        add_action(
          'edd_edit_discount_form_top',
          fn($discountId, $discount) => $this->render(
            is_numeric($discountId) ? (int) $discountId : null,
            $discount instanceof \EDD_Discount ? $discount : null
          ),
          10,
          2
        );

        // Enqueue required scripts on the discounts add/edit page.
        add_action('admin_enqueue_scripts', fn() => $this->enqueueScripts());

        // Handle discount created.
        add_action(
          'edd_post_insert_discount',
          fn($args, $discountId) => $this->handleDiscountCreate((int) $discountId),
          10,
          2
        );

        // Handle discount updated (capture the prior code first, for renames).
        add_action(
          'edd_pre_update_discount',
          fn($args, $discountId) => $this->handleBeforeDiscountUpdate((int) $discountId),
          10,
          2
        );
        add_action(
          'edd_post_update_discount',
          fn($args, $discountId) => $this->handleDiscountUpdate((int) $discountId),
          10,
          2
        );

        // Handle discount deleted (capture the code first, before it is gone).
        add_action('edd_pre_delete_discount', fn($discountId) => $this->handleBeforeDiscountDeleted((int) $discountId));
        add_action('edd_post_delete_discount', fn($discountId) => $this->handleDiscountDelete((int) $discountId));
    }
}
