<?php

namespace Siren\Obligations\Database\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Obligations\Database\Service\Datastores\Obligation\ObligationsTable;

/**
 * Contributes Obligations tables to the Utilities Status tables report.
 *
 * @implements CanHandle<ExpectedTablesRequested>
 */
class RegisterObligationsExpectedTables implements CanHandle
{
    public function __construct(
        protected ObligationsTable $obligationsTable,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ExpectedTablesRequested) {
            return;
        }
        $event->addTable($this->obligationsTable);
    }
}
