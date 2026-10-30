<?php

namespace Siren\Jobs\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Jobs\Core\Events\JobExecutorRegistryInitiated;
use Siren\Jobs\Service\Executors\SendEmailJobExecutor;

/**
 * Registers the email job's executor with the Jobs framework. Handles
 * {@see JobExecutorRegistryInitiated}.
 *
 * @implements CanHandle<JobExecutorRegistryInitiated>
 */
class RegisterSendEmailJobExecutor implements CanHandle
{
    public function handle(Event $event): void
    {
        $event->addExecutor(SendEmailJobExecutor::class);
    }
}
