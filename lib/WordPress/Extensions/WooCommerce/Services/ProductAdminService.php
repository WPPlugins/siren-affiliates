<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Template\Exceptions\TemplateException;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanRender;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolvePaths;
use Siren\Vendor\PHPNomad\Template\Interfaces\CanResolveUrls;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\WordPress\Integration\Traits\ProvidesAdminFormAllowedHtml;

class ProductAdminService
{
    use ProvidesAdminFormAllowedHtml;

    protected CanRender $render;
    protected CollaboratorDatastore $collaborators;
    protected LoggerStrategy $logger;
    protected AdminEnqueueService $scripts;
    protected MappingDatastore $mappings;
    protected CanResolvePaths $pathResolver;

    public function __construct(CanResolvePaths $pathResolver, AdminEnqueueService $scripts, CanRender $render, CollaboratorDatastore $collaborators, MappingDatastore $mappings, LoggerStrategy $loggerStrategy)
    {
        $this->pathResolver = $pathResolver;
        $this->scripts = $scripts;
        $this->logger = $loggerStrategy;
        $this->collaborators = $collaborators;
        $this->render = $render;
        $this->mappings = $mappings;
    }

    protected function setupTab($tabs)
    {
        $tabs['siren_collaborator_data'] = [
            'label' => 'Assign To Collaborators',
            'target' => 'siren_collaborator_data',
            'class' => [],
        ];
        return $tabs;
    }

    protected function render()
    {
        $product = get_the_ID();
        echo wp_kses(
            $this->render->render($this->pathResolver->getPath('wc::public/products/admin'), [
                'product' => $product
            ]),
            $this->getAdminFormAllowedHtml()
        );
    }

    protected function enqueueScripts()
    {
        $screen = get_current_screen();

        if (isset($screen->id) && 'product' === $screen->post_type) {
            $this->scripts->enqueueAdminScripts();
        }
    }

    /**
     * Loads the collaborator mappings currently assigned to a WooCommerce product.
     *
     * @param int $productId
     * @return Mapping[]
     * @throws DatastoreErrorException
     */
    protected function getExistingMappings(int $productId): array
    {
        return array_filter(
            $this->mappings->andWhere([
                ['column' => 'externalId', 'operator' => '=', 'value' => $productId],
                ['column' => 'externalType', 'operator' => '=', 'value' => 'wc_product'],
                ['column' => 'localType', 'operator' => '=', 'value' => 'collaborator']
            ]),
            fn($mapping) => $mapping instanceof Mapping
        );
    }

    protected function handleSave($product)
    {
        try {
            // Verify the request origin before reading any other input.
            $nonce = isset($_POST['siren_assign_wc_product_collaborators_nonce'])
                ? sanitize_text_field(wp_unslash($_POST['siren_assign_wc_product_collaborators_nonce']))
                : '';
            if (!$nonce || !wp_verify_nonce($nonce, 'siren_assign_wc_product_collaborators')) {
                return;
            }

            $productId = is_object($product) && is_callable([$product, 'get_id'])
                ? (int) call_user_func([$product, 'get_id'])
                : 0;
            if ($productId <= 0) {
                return;
            }

            if (!current_user_can('edit_post', $productId)) {
                return;
            }

            $collaboratorIds = filter_input(
                INPUT_POST,
                'siren-product-collaborators',
                FILTER_SANITIZE_NUMBER_INT,
                ['flags' => FILTER_REQUIRE_ARRAY]
            );
            if (!is_array($collaboratorIds)) {
                return;
            }

            $collaboratorIds = array_values(array_filter(array_map('absint', $collaboratorIds)));
            $collaborators = $this->collaborators->findMultiple(Arr::cast($collaboratorIds, 'int'));

            // Clear existing mappings
            $existingMappings = $this->getExistingMappings($productId);

            foreach ($existingMappings as $mapping) {
                $this->mappings->delete(
                    $mapping->getLocalId(),
                    $mapping->getLocalType(),
                    $productId,
                    'wc_product'
                );
            }

            // Create new mappings
            foreach($collaborators as $collaborator) {
                $this->mappings->create([
                    'externalId' => $productId,
                    'localId' => $collaborator->getId(),
                    'localType' => 'collaborator',
                    'externalType' => 'wc_product'
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    public function init()
    {
        add_filter('woocommerce_product_data_tabs', fn($tabs) => $this->setupTab($tabs));
        add_action('woocommerce_product_data_panels', fn() => $this->render());
        add_action('admin_enqueue_scripts', fn() => $this->enqueueScripts());
        add_action('woocommerce_admin_process_product_object', fn($product) => $this->handleSave($product), 10, 2);
    }
}
