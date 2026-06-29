<?php

namespace Siren\ProgramGroups\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\ProgramGroups\Service\Datastores\ProgramGroup\ProgramGroupsTable;
use Siren\ProgramGroups\Service\Datastores\ProgramsProgramGroups\ProgramsProgramGroupsTable;

/**
 * Contributes ProgramGroups tables to the Utilities Status tables report.
 *
 * @implements CanHandle<ExpectedTablesRequested>
 */
class RegisterProgramGroupsExpectedTables implements CanHandle
{
    public function __construct(
        protected ProgramGroupsTable $programGroupsTable,
        protected ProgramsProgramGroupsTable $programsProgramGroupsTable,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ExpectedTablesRequested) {
            return;
        }
        $event->addTable($this->programGroupsTable);
        $event->addTable($this->programsProgramGroupsTable);
    }
}
