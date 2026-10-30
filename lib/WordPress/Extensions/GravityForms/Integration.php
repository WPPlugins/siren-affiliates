<?php

namespace Siren\WordPress\Extensions\GravityForms;

use Siren\Products\Core\Interfaces\HasProductRecords;
use Siren\WordPress\Extensions\GravityForms\Services\GravityFormsProducts;
use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasEventBindings;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasLoadCondition;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Commerce\Events\LeadTriggered;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Extensions\Core\Enums\Features;
use Siren\Extensions\Core\Enums\StoreFeature;
use Siren\Extensions\Core\Traits\ShowsStoreFeatures;
use Siren\Extensions\Core\Interfaces\Extension;
use Siren\Transactions\Core\Interfaces\HasTransactionSources;
use Siren\WordPress\Extensions\GravityForms\Listeners\InitializeGravityFormsAddon;
use Siren\WordPress\Extensions\GravityForms\Services\ProductFieldAdminService;
use Siren\WordPress\Extensions\GravityForms\Services\SirenMergeTagProvider;
use Siren\WordPress\Extensions\GravityForms\Transformers\LeadTriggeredTransformer;
use Siren\WordPress\Extensions\GravityForms\Transformers\SaleTriggeredTransformer;

class Integration implements Extension, HasEventBindings, HasListeners, HasLoadCondition, CanSetContainer, Loadable, HasTransactionSources, HasProductRecords
{
    use HasSettableContainer;
    use ShowsStoreFeatures;

    protected bool $isActive = false;

    public function getName(): string
    {
        return 'Gravity Forms';
    }

    public function getDescription(): string
    {
        return 'Integrates Gravity Forms submissions with Siren Affiliates, enabling commission tracking for form-based sales and lead generation';
    }

    public function canActivate(): bool
    {
        return class_exists('GFForms') || class_exists('GFCommon');
    }

    public function getSupports(): array
    {
        return [Features::Forms, Features::Products];
    }

    public function getEventBindings(): array
    {
        $saleTransformerCallback = fn($entry, $form) => $this->container->get(
            SaleTriggeredTransformer::class
        )->getSaleTriggeredEvent($entry, $form);

        $leadTransformerCallback = fn($entry, $form) => $this->container->get(
            LeadTriggeredTransformer::class
        )->getLeadTriggeredEvent($entry, $form);

        return [
            SaleTriggered::class => [
                [
                    'action' => 'gform_after_submission',
                    'transformer' => $saleTransformerCallback,
                ],
            ],
            LeadTriggered::class => [
                [
                    'action' => 'gform_after_submission',
                    'transformer' => $leadTransformerCallback,
                ],
            ],
        ];
    }

    public function getListeners(): array
    {
        return [
            Ready::class => [
                InitializeGravityFormsAddon::class
            ],
        ];
    }

    public function shouldLoad(): bool
    {
        return $this->canActivate();
    }

    public function getIsActive(): bool
    {
        return $this->isActive;
    }

    /**
     * @inheritDoc
     * @see \Siren\Transactions\Service\Listeners\RegisterTransactionSources::handle()
     */
    public function getTransactionSources(): array
    {
        return ['gf_form' => 'Gravity Forms'];
    }

    public function load(): void
    {
        $this->isActive = true;

        // Initialize admin UI for assigning collaborators to product fields
        add_action('plugins_loaded', fn() => $this->whenShown(StoreFeature::RecordLinkPanels, fn() => $this->container->get(ProductFieldAdminService::class)->init()));

        // Initialize merge tag provider for Gravity Forms notifications
        add_action('plugins_loaded', fn() => $this->container->get(SirenMergeTagProvider::class)->init());

        // A form save can change several product fields at once, so the form
        // hooks raise one product event for each.
        $this->productRecords()->hook();
    }

    public static function getId(): string
    {
        return 'gf';
    }

    public function getRootPath(): string
    {
        return SIREN_GRAVITYFORMS_ROOT;
    }

    /**
     * The store's product fields. Their form hooks raise the product events.
     */
    protected function productRecords(): GravityFormsProducts
    {
        return $this->container->get(GravityFormsProducts::class);
    }

    public function getProductIntegration(): string
    {
        return GravityFormsProducts::INTEGRATION;
    }

    public function countProductRecords(): int
    {
        return $this->productRecords()->count();
    }

    /** @inheritDoc */
    public function getProductRecords(int $offset, int $limit): array
    {
        return $this->productRecords()->page($offset, $limit);
    }
}
