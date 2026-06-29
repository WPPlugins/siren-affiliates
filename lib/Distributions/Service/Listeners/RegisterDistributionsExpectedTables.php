<?php

namespace Siren\Distributions\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Distributions\Service\Datastores\Distributor\DistributorsTable;
use Siren\Distributions\Service\Datastores\Distribution\DistributionsTable;
use Siren\Distributions\Service\Datastores\Allocation\AllocationsTable;

/**
 * Contributes Distributions tables to the Utilities Status tables report.
 *
 * @implements CanHandle<ExpectedTablesRequested>
 */
class RegisterDistributionsExpectedTables implements CanHandle
{
    public function __construct(
        protected DistributorsTable $distributorsTable,
        protected DistributionsTable $distributionsTable,
        protected AllocationsTable $allocationsTable,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ExpectedTablesRequested) {
            return;
        }
        $event->addTable($this->distributorsTable);
        $event->addTable($this->distributionsTable);
        $event->addTable($this->allocationsTable);
    }
}
