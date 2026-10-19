<?php

namespace Siren\Conversions\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Conversions\Core\Events\ConversionResolverRegistryInitiated;
use Siren\Conversions\Core\Events\ConversionTypeRegistryInitiated;
use Siren\Conversions\Core\Facades\Conversions;
use Siren\Conversions\Core\Listeners\RegisterConversionFieldStrategies;
use Siren\Conversions\Core\Listeners\RegisterCoreConversionResolvers;
use Siren\Conversions\Core\Listeners\RegisterCoreConversionTypes;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;

/**
 * The Core half of the Conversions contracts package: the facade, and the
 * conversion types and field resolvers every build that knows conversions
 * needs, with or without the engine.
 *
 * The engine's listeners load from {@see \Siren\Conversions\Engine\Core\Initializer}.
 */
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
        ];
    }
}
