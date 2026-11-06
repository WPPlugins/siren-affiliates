<?php

namespace Siren\Opportunities\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\HasTaskHandlers;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore as OpportunityDatastoreInterface;
use Siren\Opportunities\Core\Datastores\Opportunity\OpportunityDatastore;
use Siren\Opportunities\Core\Interfaces\ActiveTriggerTypesDatastore;
use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService as OpportunityLocatorServiceInterface;
use Siren\Opportunities\Core\Interfaces\OpportunityStrategyLocatorService;
use Siren\Opportunities\Core\Interfaces\OpportunityPruningHold;
use Siren\Opportunities\Core\Interfaces\OpportunityPruningService as OpportunityPruningServiceInterface;
use Siren\Opportunities\Core\Interfaces\VisitorOpportunityResolver;
use Siren\Opportunities\Service\Datastores\ActiveTriggerTypes;
use Siren\Opportunities\Service\Listeners\RegisterOpportunityRepairActions;
use Siren\Opportunities\Service\Rest\GetOpportunities;
use Siren\Opportunities\Service\Rest\GetOpportunityById;
use Siren\Opportunities\Service\Rest\UpdateOpportunity;
use Siren\Opportunities\Service\Services\OpportunityLocatorService;
use Siren\Opportunities\Service\Services\OpportunityTriggerStrategyLocatorService;
use Siren\Opportunities\Service\Services\JustInTimeOpportunityResolver;
use Siren\Opportunities\Service\Services\NoOpportunityPruningHold;
use Siren\Opportunities\Service\Services\OpportunityPruningService;
use Siren\Utilities\Core\Events\RepairActionsRequested;
use Siren\Opportunities\Core\Tasks\PruneOpportunities;
use Siren\Opportunities\Service\Handlers\HandlePruneOpportunities;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasListeners, HasControllers, HasTaskHandlers
{
    use HasSettableContainer;

    public function getClassDefinitions(): array
    {
        return [
            OpportunityDatastore::class => OpportunityDatastoreInterface::class,
            OpportunityLocatorService::class => OpportunityLocatorServiceInterface::class,
            OpportunityTriggerStrategyLocatorService::class => OpportunityStrategyLocatorService::class,
            ActiveTriggerTypes::class => ActiveTriggerTypesDatastore::class,
            OpportunityPruningService::class => OpportunityPruningServiceInterface::class,
            // Siren Cloud and the connector bind their own holds later.
            NoOpportunityPruningHold::class => OpportunityPruningHold::class,
            JustInTimeOpportunityResolver::class => VisitorOpportunityResolver::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            RepairActionsRequested::class => [
                RegisterOpportunityRepairActions::class,
            ],
        ];
    }

    public function getTaskHandlers(): array
    {
        return [PruneOpportunities::class => HandlePruneOpportunities::class];
    }

    /** @inheritDoc */
    public function getControllers(): array
    {
        return [
            GetOpportunityById::class,
            GetOpportunities::class,
            UpdateOpportunity::class,
        ];
    }
}
