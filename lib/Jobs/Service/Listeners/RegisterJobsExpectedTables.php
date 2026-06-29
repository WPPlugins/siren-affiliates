<?php

namespace Siren\Jobs\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Jobs\Service\Datastores\Job\JobsTable;

/**
 * Contributes the unified jobs table to the Utilities Status tables report.
 *
 * @implements CanHandle<ExpectedTablesRequested>
 */
class RegisterJobsExpectedTables implements CanHandle
{
    public function __construct(protected JobsTable $jobsTable)
    {
    }

    public function handle(Event $event): void
    {
        assert($event instanceof ExpectedTablesRequested);
        $event->addTable($this->jobsTable);
    }
}
