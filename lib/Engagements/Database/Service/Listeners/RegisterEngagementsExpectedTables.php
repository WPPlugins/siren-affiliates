<?php

namespace Siren\Engagements\Database\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Engagements\Database\Service\Datastores\Engagement\EngagementsTable;

/**
 * Contributes Engagements tables to the Utilities Status tables report.
 *
 * @implements CanHandle<ExpectedTablesRequested>
 */
class RegisterEngagementsExpectedTables implements CanHandle
{
    public function __construct(
        protected EngagementsTable $engagementsTable,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ExpectedTablesRequested) {
            return;
        }
        $event->addTable($this->engagementsTable);
    }
}
