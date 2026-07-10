<?php

namespace Siren\Opportunities\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore as OpportunityDatastoreInterface;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastoreHandler;
use Siren\Opportunities\Core\Datastores\Opportunity\OpportunityDatastore;
use Siren\Opportunities\Core\Interfaces\ActiveTriggerTypesDatastore;
use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService as OpportunityLocatorServiceInterface;
use Siren\Opportunities\Core\Interfaces\OpportunityStrategyLocatorService;
use Siren\Opportunities\Service\Datastores\ActiveTriggerTypes;
use Siren\Opportunities\Service\Datastores\Opportunity\OpportunityDatabaseDatastoreHandler;
use Siren\Opportunities\Service\Listeners\RegisterOpportunitiesExpectedTables;
use Siren\Opportunities\Service\Listeners\RegisterOpportunityRepairActions;
use Siren\Opportunities\Service\Rest\GetOpportunities;
use Siren\Opportunities\Service\Rest\GetOpportunityById;
use Siren\Opportunities\Service\Rest\UpdateOpportunity;
use Siren\Opportunities\Service\Services\OpportunityLocatorService;
use Siren\Opportunities\Service\Services\OpportunityTriggerStrategyLocatorService;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Utilities\Core\Events\RepairActionsRequested;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasListeners, HasControllers
{
    use HasSettableContainer;

    public function getClassDefinitions(): array
    {
        return [
            OpportunityDatabaseDatastoreHandler::class => OpportunityDatastoreHandler::class,
            OpportunityDatastore::class => OpportunityDatastoreInterface::class,
            OpportunityLocatorService::class => OpportunityLocatorServiceInterface::class,
            OpportunityTriggerStrategyLocatorService::class => OpportunityStrategyLocatorService::class,
            ActiveTriggerTypes::class => ActiveTriggerTypesDatastore::class,

        ];
    }

    public function getListeners(): array
    {
        return [
            RepairActionsRequested::class => [
                RegisterOpportunityRepairActions::class,
            ],
            ExpectedTablesRequested::class => [
                RegisterOpportunitiesExpectedTables::class,
            ],
        ];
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
