<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Service\Executors\SendCollaboratorInvitationJobExecutor;
use Siren\Jobs\Core\Events\JobExecutorRegistryInitiated;

/**
 * Registers the invitation job with the job system.
 *
 * @implements CanHandle<JobExecutorRegistryInitiated>
 */
class RegisterCollaboratorInvitationJobExecutor implements CanHandle
{
    /**
     * @param JobExecutorRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addExecutor(SendCollaboratorInvitationJobExecutor::class);
    }
}
