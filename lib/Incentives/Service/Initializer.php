<?php

namespace Siren\Incentives\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Loader\Traits\CanLoadInitializers;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Conversions\Core\Events\ConversionRejected;
use Siren\Incentives\Core\Events\LeadDuplicationCheckRequested;
use Siren\Distributions\Core\Handlers\AddValueToMetrics;
use Siren\Incentives\Core\Handlers\RejectObligations;
use Siren\Distributions\Core\Handlers\SubtractRefundedValueFromMetrics;
use Siren\Distributions\Core\Interfaces\DistributionIncentiveResolverStorageService;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore as IncentiveConfigDatastoreInterface;
use Siren\Incentives\Core\Interfaces\IncentiveResolverStorageService;
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;
use Siren\Incentives\Core\Interfaces\ProgramTransactionDetailProductSkuDatastore as ProgramTransactionDetailProductSkuDatastoreInterface;
use Siren\Incentives\Core\Interfaces\TransactionDetailLineItemTypesDatastore as ProgramTransactionDetailLineItemTypesDatastoreInterface;
use Siren\Incentives\Core\Interfaces\TransactionDetailMustBeOwnerSettingDatastore;
use Siren\Incentives\Core\Interfaces\TransactionDetailProductCategoryDatastore as ProgramTransactionDetailProductCategoryDatastoreInterface;
use Siren\Incentives\Service\Datastore\IncentiveConfigDatastore;
use Siren\Incentives\Service\Datastore\ProgramTransactionDetailProductSkuDatastore;
use Siren\Incentives\Service\Datastore\RequiresOwnershipDatastore;
use Siren\Incentives\Service\Datastore\TransactionDetailProductCategoryDatastore;
use Siren\Incentives\Service\Datastore\TransactionDetailProductLineItemTypesDatastore;
use Siren\Incentives\Service\Listeners\ValidateDuplicateLeadFromOpportunities;
use Siren\Distributions\Service\Services\DistributionIncentiveResolverRegistryService;
use Siren\Incentives\Service\Rest\GetIncentiveResolvers;
use Siren\Incentives\Service\Rest\GetIncentiveTypes;
use Siren\Incentives\Service\Rest\GetTransactionCompilers;
use Siren\Incentives\Service\Services\IncentiveRegistryService;
use Siren\Incentives\Service\Services\IncentiveResolverRegistryService;
use Siren\Transactions\Core\Events\TransactionCreated;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Incentives\Service\Listeners\RegisterIncentiveStatusContributors;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasListeners, HasControllers
{
    use HasSettableContainer;
    use CanLoadInitializers;

    public function getClassDefinitions(): array
    {
        return [
            IncentiveRegistryService::class => IncentiveStorageService::class,
            IncentiveResolverRegistryService::class => IncentiveResolverStorageService::class,
            DistributionIncentiveResolverRegistryService::class => DistributionIncentiveResolverStorageService::class,
            IncentiveConfigDatastore::class => IncentiveConfigDatastoreInterface::class,
            TransactionDetailProductCategoryDatastore::class => ProgramTransactionDetailProductCategoryDatastoreInterface::class,
            TransactionDetailProductLineItemTypesDatastore::class => ProgramTransactionDetailLineItemTypesDatastoreInterface::class,
            ProgramTransactionDetailProductSkuDatastore::class => ProgramTransactionDetailProductSkuDatastoreInterface::class,
            RequiresOwnershipDatastore::class => TransactionDetailMustBeOwnerSettingDatastore::class
        ];
    }

    public function getListeners(): array
    {
        return [
            ConversionRejected::class => RejectObligations::class,
            RefundTriggered::class => SubtractRefundedValueFromMetrics::class,
            TransactionCreated::class => AddValueToMetrics::class,
            LeadDuplicationCheckRequested::class => ValidateDuplicateLeadFromOpportunities::class,
            StatusReportRequested::class => [
                RegisterIncentiveStatusContributors::class,
            ],
        ];
    }

    /**
     * Returns the REST controllers for the Incentives domain.
     *
     * @return array<class-string> Array of controller class names
     */
    public function getControllers(): array
    {
        return [
            GetIncentiveTypes::class,
            GetIncentiveResolvers::class,
            GetTransactionCompilers::class,
        ];
    }
}