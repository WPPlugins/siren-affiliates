<?php

namespace Siren\Fulfillments\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Fulfillments\Core\Datastores\Autofulfiller\AutofulfillerDatastore;
use Siren\Fulfillments\Core\Datastores\Autofulfiller\Interfaces\AutofulfillerDatastoreHandler;
use Siren\Fulfillments\Core\Datastores\Autofulfiller\Interfaces\AutofulfillerDatastore as AutofulfillerDatastoreInterface;
use Siren\Fulfillments\Core\Datastores\Fulfillment\Interfaces\FulfillmentDatastore as FulfillmentDatastoreInterface;
use Siren\Fulfillments\Core\Datastores\Fulfillment\Interfaces\FulfillmentDatastoreHandler;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore as PayoutDatastoreInterface;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastoreHandler;
use Siren\Fulfillments\Core\Datastores\Fulfillment\FulfillmentDatastore;
use Siren\Fulfillments\Core\Events\FulfillmentResolverRegistryInitiated;
use Siren\Fulfillments\Core\Events\PayoutResolverRegistryInitiated;
use Siren\Fulfillments\Core\Interfaces\FulfillmentGenerationService as FulfillmentGenerationServiceInterface;
use Siren\Fulfillments\Service\Datastores\Autofulfiller\AutofulfillerDatabaseDatastoreHandler;
use Siren\Fulfillments\Service\Datastores\Fulfillment\FulfillmentDatabaseDatastoreHandler;
use Siren\Fulfillments\Core\Datastores\Payout\PayoutDatastore;
use Siren\Fulfillments\Service\Datastores\Payout\PayoutDatabaseDatastoreHandler;
use Siren\Fulfillments\Service\Rest\DeleteFulfillment;
use Siren\Fulfillments\Service\Rest\ExportPayouts;
use Siren\Fulfillments\Service\Rest\FulfillmentBulkAction;
use Siren\Fulfillments\Service\Rest\GenerateFulfillments;
use Siren\Fulfillments\Service\Rest\GetFulfillmentById;
use Siren\Fulfillments\Service\Rest\GetFulfillments;
use Siren\Fulfillments\Service\Rest\GetPayoutById;
use Siren\Fulfillments\Service\Rest\GetPayouts;
use Siren\Fulfillments\Service\Listeners\RegisterExtendedFulfillmentResolvers;
use Siren\Fulfillments\Service\Listeners\RegisterExtendedPayoutResolvers;
use Siren\Fulfillments\Service\Rest\PayoutBulkAction;
use Siren\Fulfillments\Service\Rest\UpdateFulfillment;
use Siren\Fulfillments\Service\Services\FulfillmentGenerationService;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Fulfillments\Service\Listeners\RegisterFulfillmentsExpectedTables;
use Siren\Fulfillments\Service\Listeners\RegisterFulfillmentsUtilitiesCounts;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasControllers, HasListeners
{
    use HasSettableContainer;

    public function getClassDefinitions(): array
    {
        return [
            // Fulfillments
            FulfillmentDatabaseDatastoreHandler::class => FulfillmentDatastoreHandler::class,
            FulfillmentDatastore::class => FulfillmentDatastoreInterface::class,

            // Payouts
            PayoutDatabaseDatastoreHandler::class => PayoutDatastoreHandler::class,
            PayoutDatastore::class => PayoutDatastoreInterface::class,

            // Autofulfillers
            AutofulfillerDatabaseDatastoreHandler::class => AutofulfillerDatastoreHandler::class,
            AutofulfillerDatastore::class => AutofulfillerDatastoreInterface::class,

            // Services
            FulfillmentGenerationService::class => FulfillmentGenerationServiceInterface::class,
        ];
    }

    /**
     * Returns the REST controllers for the Fulfillments domain.
     *
     * @return array<class-string> Controller class names
     */
    public function getControllers(): array
    {
        return [
            // Fulfillment endpoints
            GetFulfillments::class,
            GetFulfillmentById::class,
            UpdateFulfillment::class,
            DeleteFulfillment::class,
            FulfillmentBulkAction::class,
            GenerateFulfillments::class,
            // Payout endpoints
            GetPayouts::class,
            GetPayoutById::class,
            PayoutBulkAction::class,
            ExportPayouts::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            FulfillmentResolverRegistryInitiated::class => RegisterExtendedFulfillmentResolvers::class,
            PayoutResolverRegistryInitiated::class => RegisterExtendedPayoutResolvers::class,
            UtilitiesInfoRequested::class => [
                RegisterFulfillmentsUtilitiesCounts::class,
            ],
            ExpectedTablesRequested::class => [
                RegisterFulfillmentsExpectedTables::class,
            ],
        ];
    }
}
