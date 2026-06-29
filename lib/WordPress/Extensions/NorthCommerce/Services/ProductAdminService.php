<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\CollaboratorDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Mappings\Core\Datastores\Mapping\MappingDatastore;
use Siren\WordPress\Integration\Traits\ProvidesAdminFormAllowedHtml;

/**
 * Class ProductAdminService
 *
 * This service handles the administration of products within the NorthCommerce plugin.
 * It includes methods for rendering templates, saving product data, deleting product data,
 * and enqueuing admin scripts.
 *
 * @package Siren\WordPress\Extensions\NorthCommerce\Services
 */
class ProductAdminService
{
    use ProvidesAdminFormAllowedHtml;

    public function __construct(
     protected AdminEnqueueService $scripts,
     protected CanRender $render,
     protected CollaboratorDatastore $collaborators,
     protected MappingDatastore $mappings,
     protected LoggerStrategy $logger,
     protected CanResolvePaths $pathResolver
    ) {
    }

    /**
     * Renders the specified template.
     *
     * @param string $templatePath The path to the template.
     * @param string $root         The root context for rendering.
     * @param string $hookName     The name of the hook.
     * @param array  $templateVars Variables to pass to the template.
     *
     * @return void
     */
    protected function render($templatePath, $root, $hookName, $templateVars) : void
    {
        if ($root === 'admin' && $hookName === 'product_form_variants') {
            echo wp_kses(
                $this->render->render($this->pathResolver->getPath('nc::public/products/admin'), [
                  'productData' => $templateVars,
                ]),
                $this->getAdminFormAllowedHtml()
            );
        }
    }

    /**
     * Handles saving the product data.
     *
     * @param int $productId The ID of the product being saved.
     *
     * @return void
     */
    protected function handleSave(int $productId) : void
    {
        try {
            // Verify the request origin before reading any other input.
            $nonce = isset($_POST['siren_assign_nc_product_collaborator_nonce'])
                ? sanitize_text_field(wp_unslash($_POST['siren_assign_nc_product_collaborator_nonce']))
                : '';
            if (!$nonce || !wp_verify_nonce($nonce, 'siren_assign_nc_product_collaborator')) {
                return;
            }

            if (!current_user_can('manage_options')) {
                return;
            }

            $collaboratorId = filter_input(INPUT_POST, 'siren_product_collaborator', FILTER_SANITIZE_NUMBER_INT);

            if (! empty($productId)) {
                // Clear existing mappings.
                $this->mappings->deleteWhere([
                  ['column' => 'externalId', 'operator' => '=', 'value' => $productId],
                  ['column' => 'externalType', 'operator' => '=', 'value' => 'nc_product'],
                  ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator'],
                ]);

                // Create new mappings only if any collaborator is assigned.
                if (! empty($collaboratorId)) {
                    /** @var Collaborator $collaborator */
                    $collaborators = $this->collaborators->findMultiple(Arr::cast([absint((string) $collaboratorId)], 'int'));

                    foreach ($collaborators as $collaborator) {
                        $this->mappings->create([
                          'externalId'   => $productId,
                          'localId'      => $collaborator->getId(),
                          'localType'    => 'collaborator',
                          'externalType' => 'nc_product',
                        ]);
                    }
                }
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Handles deleting the product data.
     *
     * @param int $productId The ID of the product being deleted.
     *
     * @return void
     */
    protected function handleDelete(int $productId) : void
    {
        try {
            if (! empty($productId)) {
                // Clear existing mappings.
                $this->mappings->deleteWhere([
                  ['column' => 'externalId', 'operator' => '=', 'value' => $productId],
                  ['column' => 'externalType', 'operator' => '=', 'value' => 'nc_product'],
                  ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator'],
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Enqueues admin scripts for the products page.
     *
     * @return void
     */
    protected function enqueueScripts() : void
    {
        $screen = get_current_screen();

        // Load scripts only on the NorthCommerce Product's page.
        if (isset($screen->id) && $screen->id === 'north-commerce_page_north-commerce-products') {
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
        add_action('admin_enqueue_scripts', fn() => $this->enqueueScripts());

        add_action('north-commerce/product/created', fn($productId) => $this->handleSave($productId));
        add_action('north-commerce/product/update/success', fn($productId) => $this->handleSave($productId));
        add_action('north-commerce/product/deleted', fn($productId) => $this->handleDelete($productId));
    }
}
