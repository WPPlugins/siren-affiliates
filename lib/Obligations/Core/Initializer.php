<?php

namespace Siren\Obligations\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\Obligations\Core\Events\ObligationIssued;
use Siren\Obligations\Core\Events\ObligationResolverRegistryInitiated;
use Siren\Obligations\Core\Facades\Obligations;
use Siren\Obligations\Core\Interfaces\ObligationProperties;
use Siren\Obligations\Core\Events\ObligationStatusChanged;
use Siren\Obligations\Core\Listeners\AnnounceRewardReversed;
use Siren\Obligations\Core\Listeners\GatherEarnedReward;
use Siren\Obligations\Core\Listeners\RegisterCoreObligationResolvers;
use Siren\Obligations\Core\Listeners\RegisterObligationFieldStrategies;
use Siren\Obligations\Core\Services\NoObligationProperties;

class Initializer implements HasFacades, HasListeners, HasClassDefinitions
{
    /**
     * Rewards belong to no property, unless the platform binds its own
     * answer, as Siren Cloud does.
     *
     * @return array<class-string, class-string>
     */
    public function getClassDefinitions(): array
    {
        return [
            NoObligationProperties::class => ObligationProperties::class,
        ];
    }

    public function getFacades(): array
    {
        return [
            Obligations::instance()
        ];
    }

    public function getListeners(): array
    {
        return [
            ObligationResolverRegistryInitiated::class => RegisterCoreObligationResolvers::class,
            FieldStrategyRegistryInitiated::class => RegisterObligationFieldStrategies::class,
            // A sale or a distribution announces the rewards it issued once it is done.
            ObligationIssued::class => GatherEarnedReward::class,
            // A reward that was draft, approved or complete and was then taken back.
            ObligationStatusChanged::class => AnnounceRewardReversed::class,
        ];
    }
}
