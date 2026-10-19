<?php

namespace Siren\Transactions\Database\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Transactions\Database\Service\Datastores\Transaction\TransactionsTable;

/**
 * Contributes Transactions tables to the Utilities Status tables report.
 *
 * @implements CanHandle<ExpectedTablesRequested>
 */
class RegisterTransactionsExpectedTables implements CanHandle
{
    public function __construct(
        protected TransactionsTable $transactionsTable,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ExpectedTablesRequested) {
            return;
        }
        $event->addTable($this->transactionsTable);
    }
}
