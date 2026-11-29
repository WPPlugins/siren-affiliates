<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Service\Executors\EndTimeLimitedMembershipsJobExecutor;
use Siren\Jobs\Core\Events\JobExecutorRegistryInitiated;

/**
 * Registers the time limit run's job executor with the jobs framework, in
 * every edition. Handles {@see JobExecutorRegistryInitiated}.
 *
 * @implements CanHandle<JobExecutorRegistryInitiated>
 */
class RegisterEndTimeLimitedMembershipsJobExecutor implements CanHandle
{
    /**
     * @param JobExecutorRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addExecutor(EndTimeLimitedMembershipsJobExecutor::class);
    }
}
