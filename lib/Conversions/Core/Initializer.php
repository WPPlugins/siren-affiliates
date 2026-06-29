<?php

namespace Siren\Conversions\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Commerce\Events\LeadTriggered;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Commerce\Events\RenewalTriggered;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Commerce\Events\TransactionCompleted;
use Siren\Conversions\Core\Events\ConversionApproved;
use Siren\Conversions\Core\Events\ConversionInitialized;
use Siren\Conversions\Core\Events\ConversionRenewed;
use Siren\Conversions\Core\Events\ConversionResolverRegistryInitiated;
use Siren\Conversions\Core\Events\ConversionTypeRegistryInitiated;
use Siren\Conversions\Core\Facades\Conversions;
use Siren\Conversions\Core\Listeners\ApproveTransactionConversions;
use Siren\Conversions\Core\Listeners\BuildConversions;
use Siren\Conversions\Core\Listeners\CancelConversions;
use Siren\Conversions\Core\Listeners\InitializeLeadConversion;
use Siren\Conversions\Core\Listeners\InitializeRenewalConversion;
use Siren\Conversions\Core\Listeners\InitializeSaleConversion;
use Siren\Conversions\Core\Listeners\MarkObligationsAsPending;
use Siren\Conversions\Core\Listeners\RegisterConversionFieldStrategies;
use Siren\Conversions\Core\Listeners\RegisterCoreConversionResolvers;
use Siren\Conversions\Core\Listeners\RegisterCoreConversionTypes;
use Siren\Conversions\Core\Listeners\RenewConversions;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;

class Initializer implements HasListeners, HasFacades
{

    public function getFacades(): array
    {
        return [
            Conversions::instance()
        ];
    }

    /**
     * @inheritDoc
     */
    public function getListeners(): array
    {
        return [
            ConversionResolverRegistryInitiated::class => RegisterCoreConversionResolvers::class,
            FieldStrategyRegistryInitiated::class => RegisterConversionFieldStrategies::class,
            ConversionTypeRegistryInitiated::class => RegisterCoreConversionTypes::class,
            ConversionInitialized::class => BuildConversions::class,
            ConversionRenewed::class => RenewConversions::class,
            ConversionApproved::class => [
                MarkObligationsAsPending::class
            ],
            SaleTriggered::class => [
                InitializeSaleConversion::class
            ],
            LeadTriggered::class => [
                InitializeLeadConversion::class
            ],
            RenewalTriggered::class => [
                InitializeRenewalConversion::class
            ],
            TransactionCompleted::class => [
                ApproveTransactionConversions::class,
            ],
            RefundTriggered::class => CancelConversions::class,
        ];
    }
}
