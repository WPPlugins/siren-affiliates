<?php

namespace Siren\Fulfillments\Database\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Fulfillments\Database\Service\Datastores\Fulfillment\FulfillmentsTable;
use Siren\Fulfillments\Database\Service\Datastores\Payout\PayoutsTable;

/**
 * Contributes Fulfillments tables to the Utilities Status tables report.
 *
 * @implements CanHandle<ExpectedTablesRequested>
 */
class RegisterFulfillmentsExpectedTables implements CanHandle
{
    public function __construct(
        protected FulfillmentsTable $fulfillmentsTable,
        protected PayoutsTable $payoutsTable,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ExpectedTablesRequested) {
            return;
        }
        $event->addTable($this->fulfillmentsTable);
        $event->addTable($this->payoutsTable);
    }
}
