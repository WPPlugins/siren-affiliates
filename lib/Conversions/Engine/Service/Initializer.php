<?php

namespace Siren\Conversions\Engine\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Conversions\Core\Interfaces\ConversionAwardStrategy;
use Siren\Conversions\Core\Interfaces\ConversionAwarder;
use Siren\Conversions\Core\Interfaces\ManualAttribution;
use Siren\Conversions\Core\Interfaces\SaleIngestion;
use Siren\Conversions\Engine\Core\Services\ConversionAwardService;
use Siren\Conversions\Engine\Core\Services\SaleIngestionService;
use Siren\Conversions\Engine\Core\Services\ManualAttributionService;
use Siren\Conversions\Engine\Core\Services\StackingConversionAwardStrategy;
use Siren\Conversions\Engine\Service\Listeners\BindObligationToConversion;
use Siren\Obligations\Core\Events\ObligationIssued;

/**
 * The Service half of the Conversions engine: the default award strategy,
 * which program groups replace where they ship, and the listener that ties
 * an issued obligation to its conversion.
 */
final class Initializer implements HasClassDefinitions, HasListeners
{
    public function getClassDefinitions(): array
    {
        return [
            StackingConversionAwardStrategy::class => ConversionAwardStrategy::class,
            // The contracts other code reaches the Conversions engine through.
            ConversionAwardService::class => ConversionAwarder::class,
            SaleIngestionService::class => SaleIngestion::class,
            ManualAttributionService::class => ManualAttribution::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ObligationIssued::class => BindObligationToConversion::class,
        ];
    }
}
