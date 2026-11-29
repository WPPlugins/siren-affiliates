<?php

namespace Siren\Obligations\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Jobs\Core\Events\JobExecutorRegistryInitiated;
use Siren\Obligations\Service\Executors\CancelRewardsEarnedBeforeActiveJobExecutor;

/**
 * Registers the job that cancels a turned-away person's rewards, in every
 * edition and on Siren Cloud. Handles {@see JobExecutorRegistryInitiated}.
 *
 * @implements CanHandle<JobExecutorRegistryInitiated>
 */
class RegisterCancelRewardsEarnedBeforeActiveJobExecutor implements CanHandle
{
    /**
     * @param JobExecutorRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addExecutor(CancelRewardsEarnedBeforeActiveJobExecutor::class);
    }
}
