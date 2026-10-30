<?php

namespace Siren\Fulfillments\Service;

use Siren\Obligations\Core\Events\ObligationResolverRegistryInitiated;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Fulfillments\Core\Datastores\Fulfillment\Interfaces\FulfillmentDatastore as FulfillmentDatastoreInterface;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore as PayoutDatastoreInterface;
use Siren\Fulfillments\Core\Datastores\Fulfillment\FulfillmentDatastore;
use Siren\Core\Core\Events\DeletionBlockersRequested;
use Siren\Fulfillments\Core\Events\FulfillmentResolverRegistryInitiated;
use Siren\Fulfillments\Core\Events\PayoutResolverRegistryInitiated;
use Siren\Fulfillments\Core\Interfaces\FulfillmentGenerationService as FulfillmentGenerationServiceInterface;
use Siren\Fulfillments\Core\Datastores\Payout\PayoutDatastore;
use Siren\Fulfillments\Service\Listeners\RegisterExtendedFulfillmentResolvers;
use Siren\Fulfillments\Service\Listeners\RegisterExtendedPayoutResolvers;
use Siren\Fulfillments\Service\Services\FulfillmentGenerationService;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Fulfillments\Service\Listeners\RegisterFulfillmentsUtilitiesCounts;

final class Initializer implements HasClassDefinitions, HasListeners
{
    public function getClassDefinitions(): array
    {
        return [
            FulfillmentDatastore::class => FulfillmentDatastoreInterface::class,
            PayoutDatastore::class => PayoutDatastoreInterface::class,
            // Services
            FulfillmentGenerationService::class => FulfillmentGenerationServiceInterface::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            DeletionBlockersRequested::class => Listeners\AddOutstandingMoneyDeletionBlockers::class,
            FulfillmentResolverRegistryInitiated::class => RegisterExtendedFulfillmentResolvers::class,
            PayoutResolverRegistryInitiated::class => RegisterExtendedPayoutResolvers::class,
            ObligationResolverRegistryInitiated::class => Listeners\RegisterObligationPayoutResolvers::class,
            UtilitiesInfoRequested::class => [
                RegisterFulfillmentsUtilitiesCounts::class,
            ],
            // A collaborator who is still owed a payout is neither deleted nor erased.
        ];
    }
}
