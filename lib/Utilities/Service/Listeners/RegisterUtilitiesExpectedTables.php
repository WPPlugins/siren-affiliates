<?php

namespace Siren\Utilities\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Utilities\Service\Datastores\LogEntry\LogEntriesTable;
use Siren\Utilities\Service\Datastores\Moment\MomentsTable;

/**
 * Contributes Utilities tables to the Utilities Status tables report.
 *
 * @implements CanHandle<ExpectedTablesRequested>
 */
class RegisterUtilitiesExpectedTables implements CanHandle
{
    public function __construct(
        protected LogEntriesTable $sirenLogEntriesTable,
        protected MomentsTable $momentsTable,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ExpectedTablesRequested) {
            return;
        }
        $event->addTable($this->sirenLogEntriesTable);
        $event->addTable($this->momentsTable);
    }
}
