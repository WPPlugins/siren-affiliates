<?php

namespace Siren\Opportunities\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Utilities\Core\Events\RepairActionsRequested;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore as OpportunityDatastoreInterface;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastoreHandler;
use Siren\Opportunities\Core\Datastores\Opportunity\OpportunityDatastore;
use Siren\Opportunities\Core\Interfaces\ActiveTriggerTypesDatastore;
use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService as OpportunityLocatorServiceInterface;
use Siren\Opportunities\Core\Interfaces\OpportunityStrategyLocatorService;
use Siren\Opportunities\Service\Datastores\ActiveTriggerTypes;
use Siren\Opportunities\Service\Datastores\Opportunity\OpportunityDatabaseDatastoreHandler;
use Siren\Opportunities\Service\Listeners\RegisterOpportunityRepairActions;
use Siren\Opportunities\Service\Services\OpportunityLocatorService;
use Siren\Opportunities\Service\Services\OpportunityTriggerStrategyLocatorService;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Opportunities\Service\Listeners\RegisterOpportunitiesExpectedTables;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasListeners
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
}