<?php

namespace Siren\Utilities\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Utilities\Service\Datastores\LogEntry\LogEntriesTable;

/**
 * Contributes Utilities tables to the Utilities Status tables report.
 *
 * @implements CanHandle<ExpectedTablesRequested>
 */
class RegisterUtilitiesExpectedTables implements CanHandle
{
    public function __construct(
        protected LogEntriesTable $sirenLogEntriesTable,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ExpectedTablesRequested) {
            return;
        }
        $event->addTable($this->sirenLogEntriesTable);
    }
}
