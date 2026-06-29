<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Services;

use NorthCommerce\Models\CouponModel;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Collaborators\Core\Datastores\Collaborator\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\WordPress\Integration\Traits\ProvidesAdminFormAllowedHtml;

/**
 * Handles the administration of coupons within the NorthCommerce plugin.
 *
 * Provides functionality for creating, updating, and deleting coupons,
 * and manages related collaborator aliases and data interactions.
 */
class CouponAdminService
{
    use ProvidesAdminFormAllowedHtml;

    /**
     * @var ?int $requestedCollaboratorId The ID of the collaborator associated with the coupon.
     */
    public ?int $requestedCollaboratorId = 0;

    /**
     * @var string $couponCodeToDelete The coupon code to be deleted.
     */
    public string $couponCodeToDelete;

    /**
     * @var int $couponId The ID of the coupon being updated.
     */
    protected $couponId;

    /**
     * @var string $oldCouponCode The original code of the coupon being updated.
     */
    protected string $oldCouponCode;

    /**
     * @var string $newCouponCode The new code of the coupon being updated.
     */
    protected string $newCouponCode;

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
            echo wp_kses(
                $this->render->render($this->pathResolver->getPath('nc::public/coupons/admin'), [
                  'couponData' => $templateVars,
                ]),
                $this->getAdminFormAllowedHtml()
            );
        }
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
        // North Commerce's coupon REST route authenticates via the core
        // X-WP-Nonce; gate the collaborator assignment on capability as well.
        if (!current_user_can('manage_options')) {
            return;
        }

        $data = $request->get_json_params();

        $couponSirenCollaboratorId = Arr::get($data, 'siren_coupon_collaborator', 0);
        if (! empty($couponSirenCollaboratorId)) {
            $this->requestedCollaboratorId = $couponSirenCollaboratorId;
        }
    }

    /**
     * Handles saving the coupon data.
     *
     * @param array $couponData The data of the coupon being saved.
     *
     * @return void
     */
    protected function handleSave(array $couponData) : void
    {
        try {
            if (! empty($couponData) && $this->requestedCollaboratorId) {
                /** @var Collaborator $collaborator */
                try {
                    $collaborator = $this->collaborators->find((int)$this->requestedCollaboratorId);
                } catch (RecordNotFoundException $e) {
                    return;
                }

                $couponCode = Arr::get($couponData, 'name');

                $this->aliases->deleteWhere([
                  ['column' => 'code', 'operator' => '=', 'value' => $couponCode],
                  ['column' => 'type', 'operator' => '=', 'value' => 'coupon'],
                ]);

                $this->aliases->create([
                  'code'           => $couponCode,
                  'type'           => 'coupon',
                  'collaboratorId' => $collaborator->getId(),
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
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
        // See handleBeforeSave — capability gate on top of NC's REST auth.
        if (!current_user_can('manage_options')) {
            return;
        }

        $data = $request->get_json_params();

        $couponSirenCollaboratorId = Arr::get($data, 'siren_coupon_collaborator');

        $newCouponCode = Arr::get($data, 'coupon_name');
        $couponId = Arr::get($data, 'coupon_id');

        $this->newCouponCode = $newCouponCode;
        $this->couponId = $couponId;

        $coupon = new CouponModel();
        $couponData = $coupon->get_by_id($couponId);

        $this->oldCouponCode = Arr::get($couponData, 'name');;

        $this->requestedCollaboratorId = $couponSirenCollaboratorId;
    }

    /**
     * Updates coupon aliases.
     *
     * @return void
     */
    protected function handleUpdate() : void
    {
        try {
            // Clear old aliases.
            $this->aliases->deleteWhere([
              ['column' => 'code', 'operator' => '=', 'value' => $this->oldCouponCode],
              ['column' => 'type', 'operator' => '=', 'value' => 'coupon'],
            ]);

            if (! empty($this->requestedCollaboratorId)) {
                /** @var Collaborator $collaborator */
                try {
                    $collaborator = $this->collaborators->find((int)$this->requestedCollaboratorId);
                } catch (RecordNotFoundException $e) {
                    return;
                }

                // Create new aliases.
                $this->aliases->create([
                  'code'           => $this->newCouponCode,
                  'type'           => 'coupon',
                  'collaboratorId' => $collaborator->getId(),
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Prepares coupon data for deletion.
     *
     * @param int $couponId The ID of the coupon to be deleted.
     *
     * @return void
     */
    protected function handleBeforeDelete(int $couponId) : void
    {
        $couponModel = new CouponModel;
        $couponData = $couponModel->get_by_id($couponId);

        if (! empty($couponData)) {
            $couponCode = Arr::get($couponData, 'name');
            $this->couponCodeToDelete = $couponCode;
        }
    }

    /**
     * Deletes coupon aliases.
     *
     * @param int $couponId The ID of the coupon being deleted.
     *
     * @return void
     */
    protected function handleDelete(int $couponId) : void
    {
        try {
            if ($this->couponCodeToDelete) {
                $this->aliases->deleteWhere([
                  ['column' => 'code', 'operator' => '=', 'value' => $this->couponCodeToDelete],
                  ['column' => 'type', 'operator' => '=', 'value' => 'coupon'],
                ]);
            }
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
        add_action('north-commerce/coupon/create/success', fn($couponData) => $this->handleSave($couponData));

        add_action('north-commerce/coupon/update/before', fn($requestData) => $this->handleBeforeUpdate($requestData));
        add_action('north-commerce/coupon/update/success', fn() => $this->handleUpdate());

        add_action('north-commerce/coupon/delete/before', fn($couponId) => $this->handleBeforeDelete($couponId));
        add_action('north-commerce/coupon/delete/success', fn($couponId) => $this->handleDelete($couponId));
    }
}