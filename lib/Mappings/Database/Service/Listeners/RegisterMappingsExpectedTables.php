<?php

namespace Siren\Mappings\Database\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Mappings\Database\Service\Datastores\Mapping\MappingsTable;

/**
 * Contributes Mappings tables to the Utilities Status tables report.
 *
 * @implements CanHandle<ExpectedTablesRequested>
 */
class RegisterMappingsExpectedTables implements CanHandle
{
    public function __construct(
        protected MappingsTable $mappingsTable,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ExpectedTablesRequested) {
            return;
        }
        $event->addTable($this->mappingsTable);
    }
}
