<?php

namespace Siren\Engagements\Service;

use Siren\Vendor\PHPNomad\Core\Events\Ready;
use Siren\Vendor\PHPNomad\Datastore\Events\ModelsMerged;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Conversions\Core\Events\ConversionsAwarded;
use Siren\Engagements\Core\Datastores\Engagement\EngagementDatastore;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore as EngagementDatastoreInterface;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastoreHandler;
use Siren\Engagements\Core\Events\EngagementCompleted;
use Siren\Engagements\Core\Events\EngagementResolverRegistryInitiated;
use Siren\Engagements\Core\Events\EngagementTriggerRegistryInitiated;
use Siren\Engagements\Core\Events\TransactionTriggered;
use Siren\Engagements\Core\Interfaces\EngagementCalculationStrategyProviderService as EngagementCalculationStrategyProviderServiceInterface;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategyProviderService as EngagementStrategyProviderServiceInterface;
use Siren\Engagements\Core\Interfaces\ProgramEligibilityResolverProviderService as ProgramEligibilityResolverProviderServiceInterface;
use Siren\Engagements\Core\Listeners\EndOpportunityEngagements;
use Siren\Engagements\Core\Listeners\InitializeSaleEngagement;
use Siren\Engagements\Core\Listeners\MergeEngagementsByOpportunityId;
use Siren\Engagements\Core\Listeners\RegisterCoreEngagementTriggerStrategies;
use Siren\Engagements\Core\Listeners\RegisterEngagementTriggerStrategies;
use Siren\Engagements\Core\Listeners\UpdateEngagementStatusWhenConverted;
use Siren\Engagements\Service\Datastores\Engagement\EngagementDatabaseDatastoreHandler;
use Siren\Engagements\Service\Listeners\InvalidateOpportunityEngagements;
use Siren\Engagements\Service\Listeners\RegisterExtendedEngagementResolvers;
use Siren\Engagements\Service\Rest\GetEngagementById;
use Siren\Engagements\Service\Rest\GetEngagementCalculations;
use Siren\Engagements\Service\Rest\GetEngagements;
use Siren\Engagements\Service\Rest\GetEngagementTypes;
use Siren\Engagements\Service\Services\EngagementCalculationStrategyProviderService;
use Siren\Engagements\Service\Services\EngagementTriggerStrategyProviderService;
use Siren\Engagements\Service\Services\ProgramEligibilityResolverProviderService;
use Siren\Opportunities\Core\Events\OpportunityInvalidated;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Engagements\Service\Listeners\RegisterEngagementsExpectedTables;
use Siren\Engagements\Service\Listeners\RegisterEngagementsUtilitiesCounts;
use Siren\Engagements\Service\Listeners\RegisterEngagementStatusContributors;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasListeners, HasControllers
{
    use HasSettableContainer;

    public function getClassDefinitions(): array
    {
        return [
            // Engagements
            EngagementDatabaseDatastoreHandler::class => EngagementDatastoreHandler::class,
            EngagementDatastore::class => EngagementDatastoreInterface::class,
            EngagementTriggerStrategyProviderService::class => EngagementStrategyProviderServiceInterface::class,
            ProgramEligibilityResolverProviderService::class => ProgramEligibilityResolverProviderServiceInterface::class,
            EngagementCalculationStrategyProviderService::class => EngagementCalculationStrategyProviderServiceInterface::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            OpportunityInvalidated::class => InvalidateOpportunityEngagements::class,
            EngagementCompleted::class => EndOpportunityEngagements::class,
            ConversionsAwarded::class => UpdateEngagementStatusWhenConverted::class,
            ModelsMerged::class => MergeEngagementsByOpportunityId::class,
            EngagementTriggerRegistryInitiated::class => RegisterCoreEngagementTriggerStrategies::class,
            TransactionTriggered::class => InitializeSaleEngagement::class,
            Ready::class => RegisterEngagementTriggerStrategies::class,
            EngagementResolverRegistryInitiated::class => RegisterExtendedEngagementResolvers::class,
            StatusReportRequested::class => [
                RegisterEngagementStatusContributors::class,
            ],
            UtilitiesInfoRequested::class => [
                RegisterEngagementsUtilitiesCounts::class,
            ],
            ExpectedTablesRequested::class => [
                RegisterEngagementsExpectedTables::class,
            ],
        ];
    }

    /**
     * Returns the REST controllers for the Engagements domain.
     *
     * @return array<class-string> Array of controller class names
     */
    public function getControllers(): array
    {
        return [
            GetEngagementTypes::class,
            GetEngagementCalculations::class,
            GetEngagements::class,
            GetEngagementById::class,
        ];
    }
}