<?php

namespace Siren\Collaborators\Service\Handlers;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Collaborators\Core\Events\CollaboratorRemovedFromProgram;
use Siren\Collaborators\Core\Tasks\AnnounceCollaboratorLeftProgram;

/**
 * Raises what a collaborator leaving a program sets off, from the queue.
 *
 * It raises the one event the single-remove endpoint and the collaborators
 * bulk action raise, naming the member the task kept, and nothing else.
 * Anything this throws leaves the task to the queue, which tries it again
 * after a wait and keeps it as failed when the tries run out.
 *
 * @implements CanHandleTask<AnnounceCollaboratorLeftProgram>
 */
class HandleAnnounceCollaboratorLeftProgram implements CanHandleTask
{
    public function __construct(protected EventStrategy $events)
    {
    }

    /**
     * @param AnnounceCollaboratorLeftProgram $task
     */
    public function handle(Task $task): void
    {
        $this->events->broadcast(new CollaboratorRemovedFromProgram($task->collaboratorId, $task->programId, $task->actorId));
    }
}
