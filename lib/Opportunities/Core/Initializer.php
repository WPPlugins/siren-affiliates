<?php

namespace Siren\Opportunities\Core;

use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Facade\Interfaces\HasFacades;
use Siren\Fields\Core\Events\FieldStrategyRegistryInitiated;
use Siren\Opportunities\Core\Events\OpportunityLocatorRegistryInitiated;
use Siren\Opportunities\Core\Events\OpportunityResolverRegistryInitiated;
use Siren\Opportunities\Core\Events\OpportunityTriggerRegistryInitiated;
use Siren\Opportunities\Core\Facades\Opportunities;
use Siren\Opportunities\Core\Listeners\RegisterCoreOpportunityLocators;
use Siren\Opportunities\Core\Listeners\RegisterCoreOpportunityResolvers;
use Siren\Opportunities\Core\Listeners\RegisterCoreOpportunityTriggerStrategies;
use Siren\Opportunities\Core\Listeners\RegisterOpportunityFieldStrategies;
use Siren\Opportunities\Core\Listeners\RegisterOpportunityTriggerStrategies;
use Siren\Opportunities\Core\Listeners\RemoveDeletedOpportunityMappings;

class Initializer implements HasListeners, HasFacades
{
    public function getFacades(): array
    {
        return [
            Opportunities::instance()
        ];
    }

    public function getListeners(): array
    {
        return [
            RecordDeleted::class                        => RemoveDeletedOpportunityMappings::class,
            OpportunityLocatorRegistryInitiated::class  => RegisterCoreOpportunityLocators::class,
            OpportunityTriggerRegistryInitiated::class  => RegisterCoreOpportunityTriggerStrategies::class,
            OpportunityResolverRegistryInitiated::class => RegisterCoreOpportunityResolvers::class,
            FieldStrategyRegistryInitiated::class       => RegisterOpportunityFieldStrategies::class,
            Ready::class                                => RegisterOpportunityTriggerStrategies::class
        ];
    }
}
