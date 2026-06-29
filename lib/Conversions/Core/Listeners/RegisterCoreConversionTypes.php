<?php

namespace Siren\Conversions\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Conversions\Core\Events\ConversionTypeRegistryInitiated;
use Siren\Conversions\Core\Models\ConversionType;
use Siren\Extensions\Core\Enums\Features;
use Siren\Extensions\Service\Services\ExtensionRegistryService;

class RegisterCoreConversionTypes implements CanHandle
{
    protected ExtensionRegistryService $extensionRegistryService;

    public function __construct(ExtensionRegistryService $extensionRegistryService)
    {
        $this->extensionRegistryService = $extensionRegistryService;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        // Sales support transaction-based incentives
        $event->addConversionType('sale', fn() => new ConversionType(
            'sale',
            'Sales',
            'Sale',
            [
                'saleFixedPerProduct',
                'saleFixedPerTransaction',
                'saleTransactionPercentage'
            ]
        ));
    }

    /**
     * Adds a conversion type if any of the active integrations support it.
     *
     * @param ConversionTypeRegistryInitiated $event
     * @param string $id
     * @param string $label
     * @param string $singularLabel
     * @param array $supportedIncentives
     * @param string $feature
     * @param string ...$features
     * @return void
     */
    protected function addConversionTypeIfSupported(ConversionTypeRegistryInitiated $event, string $id, string $label, string $singularLabel, array $supportedIncentives, string $feature, string ...$features): void
    {
        if ($this->extensionRegistryService->extensionsSupportFeatures($feature, ...$features)) {
            $event->addConversionType($id, fn() => new ConversionType(
                $id,
                $label,
                $singularLabel,
                $supportedIncentives
            ));
        }
    }
}
