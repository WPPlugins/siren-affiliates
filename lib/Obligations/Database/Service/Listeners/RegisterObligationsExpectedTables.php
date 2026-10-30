<?php

namespace Siren\Obligations\Database\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Obligations\Database\Service\Datastores\Obligation\ObligationsTable;
use Siren\Obligations\Database\Service\Datastores\ObligationSupersession\ObligationSupersessionsTable;

/**
 * Contributes Obligations tables to the Utilities Status tables report.
 *
 * @implements CanHandle<ExpectedTablesRequested>
 */
class RegisterObligationsExpectedTables implements CanHandle
{
    public function __construct(
        protected ObligationsTable $obligationsTable,
        protected ?ObligationSupersessionsTable $supersessionsTable = null,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ExpectedTablesRequested) {
            return;
        }
        $event->addTable($this->obligationsTable);

        if ($this->supersessionsTable !== null) {
            $event->addTable($this->supersessionsTable);
        }
    }
}
