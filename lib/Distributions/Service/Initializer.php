<?php

namespace Siren\Distributions\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Distributions\Service\Handlers\Interceptors\BindCollaboratorToDistributors;
use Siren\Distributions\Service\Handlers\Interceptors\SaveDistributorLineItemFilters;
use Siren\Distributions\Service\Handlers\Interceptors\SaveDistributorMetricTypes;
use Siren\Distributions\Service\Handlers\Interceptors\SaveDistributorPostAllocationActions;
use Siren\Distributions\Service\Handlers\Interceptors\SaveDistributorRevenuePercentage;
use Siren\Distributions\Service\Handlers\Interceptors\SaveDistributorTransactionCompilers;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Distributions\Service\Rest\Events\DistributorActionEvent;
use Siren\Distributions\Core\Datastores\Allocation\AllocationDatastore;
use Siren\Distributions\Core\Datastores\Allocation\Interfaces\AllocationDatastore as AllocationDatastoreInterface;
use Siren\Distributions\Core\Datastores\Allocation\Interfaces\AllocationDatastoreHandler as AllocationDatastoreHandlerInterface;
use Siren\Distributions\Core\Datastores\CollaboratorsDistributors\CollaboratorsDistributorsDatastore;
use Siren\Distributions\Core\Datastores\CollaboratorsDistributors\Interfaces\CollaboratorsDistributorsDatastoreHandler as CollaboratorsDistributorsDatastoreHandlerInterface;
use Siren\Distributions\Core\Datastores\CollaboratorsDistributors\Interfaces\CollaboratorsDistributorsJunctionContextProvider;
use Siren\Distributions\Core\Datastores\DistributionTransactionCompilers\DistributionTransactionCompilerDatastore;
use Siren\Distributions\Core\Datastores\Distribution\Interfaces\DistributionDatastore as DistributionDatastoreInterface;
use Siren\Distributions\Core\Datastores\Distribution\Interfaces\DistributionDatastoreHandler;
use Siren\Distributions\Core\Datastores\Distribution\DistributionDatastore;
use Siren\Distributions\Core\Datastores\DistributionTransactionCompilers\Interfaces\DistributionTransactionCompilerDatastore as DistributionTransactionCompilerDatastoreInterface;
use Siren\Distributions\Core\Datastores\DistributorMetricTypes\DistributorMetricTypeDatastore;
use Siren\Distributions\Core\Datastores\DistributorMetricTypes\Interfaces\DistributorMetricTypeDatastore as DistributorMetricTypeDatastoreInterface;
use Siren\Distributions\Core\Datastores\DistributorMetricTypes\Interfaces\DistributorMetricTypeDatastoreHandler as DistributorMetricTypeDatastoreHandlerInterface;
use Siren\Distributions\Core\Datastores\DistributorPostAllocationActions\Interfaces\DistributorPostAllocationActionDatastore as DistributorPostAllocationActionDatastoreInterface;
use Siren\Distributions\Core\Datastores\DistributorPostAllocationActions\Interfaces\DistributorPostAllocationActionDatastoreHandler as DistributorPostAllocationActionDatastoreHandlerInterface;
use Siren\Distributions\Core\Datastores\DistributorPostAllocationActions\DistributorPostAllocationActionDatastore;
use Siren\Distributions\Core\Interfaces\PostAllocationActionStrategyProvider as PostAllocationActionStrategyProviderInterface;
use Siren\Distributions\Service\Services\PostAllocationActionStrategyProvider;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore as DistributorDatastoreInterface;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastoreHandler;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorJunctionContextProvider;
use Siren\Distributions\Core\Datastores\Distributor\DistributorDatastore;
use Siren\Distributions\Core\Events\DistributionIncentiveResolverRegistryInitiated;
use Siren\Distributions\Core\Events\DistributionResolverRegistryInitiated;
use Siren\Distributions\Core\Events\DistributorResolverRegistryInitiated;
use Siren\Distributions\Core\Handlers\AddValueToMetrics;
use Siren\Distributions\Core\Handlers\SubtractRefundedValueFromMetrics;
use Siren\Distributions\Core\Interfaces\CollaboratorsDistributorsDatastore as CollaboratorsDistributorsDatastoreInterface;
use Siren\Distributions\Core\Interfaces\DistributorScheduleStorageService;
use Siren\Distributions\Service\Datastores\Allocation\AllocationDatabaseDatastoreHandler;
use Siren\Distributions\Service\Datastores\CollaboratorsDistributors\CollaboratorsDistributorsDatabaseDatastoreHandler;
use Siren\Distributions\Service\Datastores\CollaboratorsDistributors\CollaboratorsDistributorsDatabaseJunctionContextProvider;
use Siren\Distributions\Service\Datastores\Distribution\DistributionDatabaseDatastoreHandler;
use Siren\Distributions\Service\Datastores\DistributionTransactionCompiler\DistributionTransactionCompilerDatastoreHandler;
use Siren\Distributions\Core\Datastores\DistributionTransactionCompilers\Interfaces\DistributionTransactionCompilerDatastoreHandler as DistributionTransactionCompilerDatastoreHandlerInterface;
use Siren\Distributions\Service\Datastores\DistributorMetricType\DistributorMetricTypeDatastoreHandler;
use Siren\Distributions\Service\Datastores\DistributorPostAllocationAction\DistributorPostAllocationActionDatastoreHandler;
use Siren\Distributions\Service\Datastores\Distributor\DistributorDatabaseDatastoreHandler;
use Siren\Distributions\Service\Datastores\Distributor\DistributorDatabaseJunctionContextProvider;
use Siren\Distributions\Service\Rest\CreateNewDistributor;
use Siren\Distributions\Service\Rest\DeleteDistributor;
use Siren\Distributions\Service\Rest\DistributorBulkAction;
use Siren\Distributions\Service\Rest\GetDistributionById;
use Siren\Distributions\Service\Rest\GetDistributions;
use Siren\Distributions\Service\Rest\GetDistributorById;
use Siren\Distributions\Service\Rest\GetDistributors;
use Siren\Distributions\Service\Rest\GetPostAllocationActionTypes;
use Siren\Distributions\Service\Rest\GetMetricCalculations;
use Siren\Distributions\Service\Rest\CreditMetric;
use Siren\Distributions\Service\Rest\UpdateDistributor;
use Siren\Distributions\Service\Listeners\RegisterDistributorNoteSearcher;
use Siren\Distributions\Service\Listeners\RegisterExtendedDistributionResolvers;
use Siren\Distributions\Service\Listeners\RegisterExtendedDistributorResolvers;
use Siren\Notes\Core\Events\NoteSearchRegistryInitiated;
use Siren\Distributions\Service\Services\DistributorScheduleFromConfig;
use Siren\Distributions\Service\UpgradeRoutines\InstallDistributionService;
use Siren\Distributions\Service\UpgradeRoutines\InstallDistributorSupport;
use Siren\Distributions\Service\UpgradeRoutines\MigrateMetricValueToCalculation;
use Siren\Transactions\Core\Events\TransactionCreated;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Distributions\Service\Listeners\AddDistributorsToRecipeExport;
use Siren\Distributions\Service\Listeners\AddDistributorsToRecipePreview;
use Siren\Recipes\Core\Events\RecipeExportRequested;
use Siren\Recipes\Core\Events\RecipePreviewRequested;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Distributions\Service\Listeners\RegisterDistributorsUtilitiesCounts;
use Siren\Distributions\Service\Listeners\RegisterDistributionsExpectedTables;
use Siren\Distributions\Service\Listeners\RegisterDistributionStatusContributors;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasControllers, HasListeners, HasUpdates
{
    use HasSettableContainer;

    public function getClassDefinitions(): array
    {
        return [
            // Distributions
            DistributionDatabaseDatastoreHandler::class => DistributionDatastoreHandler::class,
            DistributionDatastore::class => DistributionDatastoreInterface::class,
            DistributionTransactionCompilerDatastore::class => DistributionTransactionCompilerDatastoreInterface::class,
            DistributionTransactionCompilerDatastoreHandler::class => DistributionTransactionCompilerDatastoreHandlerInterface::class,
            DistributorScheduleFromConfig::class => DistributorScheduleStorageService::class,

            AllocationDatastore::class => AllocationDatastoreInterface::class,
            AllocationDatabaseDatastoreHandler::class => AllocationDatastoreHandlerInterface::class,

            // Distributors
            DistributorDatabaseDatastoreHandler::class => DistributorDatastoreHandler::class,
            DistributorDatabaseJunctionContextProvider::class => DistributorJunctionContextProvider::class,
            DistributorDatastore::class => DistributorDatastoreInterface::class,

            //Distributor Metric Types
            DistributorMetricTypeDatastoreHandler::class => DistributorMetricTypeDatastoreHandlerInterface::class,
            DistributorMetricTypeDatastore::class => DistributorMetricTypeDatastoreInterface::class,

            //Distributor Post-Allocation Actions
            DistributorPostAllocationActionDatastoreHandler::class => DistributorPostAllocationActionDatastoreHandlerInterface::class,
            DistributorPostAllocationActionDatastore::class => DistributorPostAllocationActionDatastoreInterface::class,
            PostAllocationActionStrategyProvider::class => PostAllocationActionStrategyProviderInterface::class,

            //Collaborator Distribution Junction
            CollaboratorsDistributorsDatabaseDatastoreHandler::class => CollaboratorsDistributorsDatastoreHandlerInterface::class,
            CollaboratorsDistributorsDatastore::class => CollaboratorsDistributorsDatastoreInterface::class,
            CollaboratorsDistributorsDatabaseJunctionContextProvider::class => CollaboratorsDistributorsJunctionContextProvider::class,
        ];
    }

    /**
     * Returns REST controllers for the Distributions domain.
     *
     * @return array<class-string> Array of controller class names
     */
    public function getControllers(): array
    {
        return [
            // Literal routes MUST register before `/{id}` parameterized routes
            // so WordPress's route matcher doesn't treat the literal segment
            // as an ID.
            GetMetricCalculations::class,
            // Literal `/distributors/<segment>` listing routes — MUST precede the
            // `/distributors/{id}` route below or WP's matcher binds the literal segment as {id}.
            // (The Plus metric-filter-types listing route registers itself from the Plus
            // initializer, also ahead of {id}.)
            GetPostAllocationActionTypes::class,
            GetDistributors::class,
            GetDistributorById::class,
            CreateNewDistributor::class,
            UpdateDistributor::class,
            DeleteDistributor::class,
            DistributorBulkAction::class,
            GetDistributions::class,
            GetDistributionById::class,
            CreditMetric::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            TransactionCreated::class => AddValueToMetrics::class,
            RefundTriggered::class => SubtractRefundedValueFromMetrics::class,

            // Distributor REST API interceptors
            DistributorActionEvent::class => [
                SaveDistributorMetricTypes::class,
                SaveDistributorTransactionCompilers::class,
                SaveDistributorRevenuePercentage::class,
                SaveDistributorLineItemFilters::class,
                SaveDistributorPostAllocationActions::class,
            ],

            // Collaborator REST API interceptors (bind distributors when creating/updating collaborators)
            CollaboratorActionEvent::class => BindCollaboratorToDistributors::class,

            // Field resolvers
            DistributorResolverRegistryInitiated::class => RegisterExtendedDistributorResolvers::class,
            DistributionResolverRegistryInitiated::class => RegisterExtendedDistributionResolvers::class,

            NoteSearchRegistryInitiated::class => RegisterDistributorNoteSearcher::class,

            StatusReportRequested::class => [
                RegisterDistributionStatusContributors::class,
            ],
            UtilitiesInfoRequested::class => [
                RegisterDistributorsUtilitiesCounts::class,
            ],
            ExpectedTablesRequested::class => [
                RegisterDistributionsExpectedTables::class,
            ],
            RecipeExportRequested::class => [
                AddDistributorsToRecipeExport::class,
            ],
            RecipePreviewRequested::class => [
                AddDistributorsToRecipePreview::class,
            ],
        ];
    }

    public function getRoutines(): array
    {
        return [
            InstallDistributionService::class,
            InstallDistributorSupport::class,
            MigrateMetricValueToCalculation::class,
        ];
    }
}
