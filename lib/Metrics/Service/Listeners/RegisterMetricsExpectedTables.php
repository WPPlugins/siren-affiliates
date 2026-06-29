<?php

namespace Siren\Metrics\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Metrics\Service\Datastores\Metric\MetricsTable;

/**
 * Contributes Metrics tables to the Utilities Status tables report.
 *
 * @implements CanHandle<ExpectedTablesRequested>
 */
class RegisterMetricsExpectedTables implements CanHandle
{
    public function __construct(
        protected MetricsTable $metricsTable,
    ) {
    }

    public function handle(Event $event): void
    {
        if (!$event instanceof ExpectedTablesRequested) {
            return;
        }
        $event->addTable($this->metricsTable);
    }
}
