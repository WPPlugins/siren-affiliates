<?php

namespace Siren\Opportunities\Database\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Opportunities\Database\Service\Datastores\Opportunity\OpportunitiesTable;

/**
 * Contributes Opportunities tables to the Utilities Status tables report.
 *
 * @implements CanHandle<ExpectedTablesRequested>
 */
class RegisterOpportunitiesExpectedTables implements CanHandle
{
    public function __construct(
        protected OpportunitiesTable $opportunitiesTable,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ExpectedTablesRequested) {
            return;
        }
        $event->addTable($this->opportunitiesTable);
    }
}
