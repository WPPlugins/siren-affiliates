<?php

namespace Siren\Utilities\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Utilities\Service\Executors\RepairJobExecutor;
use Siren\Jobs\Core\Events\JobExecutorRegistryInitiated;

/**
 * Registers the generic repair-job executor class with the Jobs framework.
 *
 * @implements CanHandle<JobExecutorRegistryInitiated>
 */
class RegisterRepairJobExecutor implements CanHandle
{
    public function handle(Event $event): void
    {
        assert($event instanceof JobExecutorRegistryInitiated);
        $event->addExecutor(RepairJobExecutor::class);
    }
}
