<?php

namespace Siren\Conversions\Database\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Conversions\Database\Service\Datastores\Conversion\ConversionsTable;

/**
 * Contributes Conversions tables to the Utilities Status tables report.
 *
 * @implements CanHandle<ExpectedTablesRequested>
 */
class RegisterConversionsExpectedTables implements CanHandle
{
    public function __construct(
        protected ConversionsTable $conversionsTable,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ExpectedTablesRequested) {
            return;
        }
        $event->addTable($this->conversionsTable);
    }
}
