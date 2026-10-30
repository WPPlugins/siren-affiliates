<?php

namespace Siren\Fulfillments\Database\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Fulfillments\Core\Datastores\Fulfillment\Interfaces\FulfillmentDatastoreHandler;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastoreHandler;
use Siren\Fulfillments\Database\Service\Datastores\Fulfillment\FulfillmentDatabaseDatastoreHandler;
use Siren\Fulfillments\Database\Service\Datastores\Payout\PayoutDatabaseDatastoreHandler;
use Siren\Fulfillments\Database\Service\Listeners\RegisterFulfillmentsExpectedTables;
use Siren\Fulfillments\Database\Service\UpgradeRoutines\AddPayoutFailureColumns;
use Siren\Fulfillments\Database\Service\UpgradeRoutines\AddPayoutWaitingColumns;
use Siren\Fulfillments\Database\Service\UpgradeRoutines\DropImportedCreditHoldFromPayouts;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;

/**
 * Fulfillments stored in its own tables: the Service half of its database
 * storage.
 */
final class Initializer implements HasClassDefinitions, HasListeners, HasUpdates
{
    public function getClassDefinitions(): array
    {
        return [
            // Fulfillments
            FulfillmentDatabaseDatastoreHandler::class => FulfillmentDatastoreHandler::class,
            // Payouts
            PayoutDatabaseDatastoreHandler::class => PayoutDatastoreHandler::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            ExpectedTablesRequested::class => [
                RegisterFulfillmentsExpectedTables::class,
            ],
        ];
    }

    public function getRoutines(): array
    {
        return [
            AddPayoutFailureColumns::class,
            DropImportedCreditHoldFromPayouts::class,
            AddPayoutWaitingColumns::class,
        ];
    }
}
