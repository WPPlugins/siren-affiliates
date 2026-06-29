<?php

namespace Siren\Fulfillments\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\Fulfillments\Core\Events\FulfillmentResolverRegistryInitiated;
use Siren\Fulfillments\Core\Events\PayoutResolverRegistryInitiated;
use Siren\Fulfillments\Core\Facades\Fulfillments;
use Siren\Fulfillments\Core\Facades\Payouts;
use Siren\Fulfillments\Core\Listeners\RegisterCoreFulfillmentResolvers;
use Siren\Fulfillments\Core\Listeners\RegisterCorePayoutResolvers;
use Siren\Fulfillments\Core\Listeners\RegisterFulfillmentFieldStrategies;
use Siren\Fulfillments\Core\Listeners\RegisterPayoutFieldStrategies;

class Initializer implements HasFacades, HasListeners
{
    public function getFacades(): array
    {
        return [
            Fulfillments::instance(),
            Payouts::instance()
        ];
    }

    public function getListeners(): array
    {
        return [
            FulfillmentResolverRegistryInitiated::class => RegisterCoreFulfillmentResolvers::class,
            PayoutResolverRegistryInitiated::class => RegisterCorePayoutResolvers::class,
            FieldStrategyRegistryInitiated::class => [
                RegisterFulfillmentFieldStrategies::class,
                RegisterPayoutFieldStrategies::class,
            ],
        ];
    }
}
