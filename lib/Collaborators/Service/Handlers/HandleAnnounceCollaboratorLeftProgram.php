<?php

namespace Siren\Collaborators\Service\Handlers;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Collaborators\Core\Enums\MembershipOutcome;
use Siren\Collaborators\Core\Events\CollaboratorRemovedFromProgram;
use Siren\Collaborators\Core\Interfaces\LeaveAnnouncer;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipChange;
use Siren\Collaborators\Core\Models\MembershipPlace;
use Siren\Collaborators\Core\Tasks\AnnounceCollaboratorLeftProgram;

/**
 * Raises what a collaborator leaving a program sets off, from the queue.
 *
 * A task that carries the token of the ledger call that removed the
 * collaborator hands that removal to the {@see LeaveAnnouncer}, in the name
 * of the member the task kept. The announcer raises the removal event the
 * single-remove endpoint and the collaborators bulk action raise, and one
 * leave keyed by the save, the same on every retry.
 *
 * A task queued before tasks kept a token carries none. It raises the
 * removal event alone, as it always did.
 *
 * Anything this throws leaves the task to the queue, which tries it again
 * after a wait and keeps it as failed when the tries run out.
 *
 * @implements CanHandleTask<AnnounceCollaboratorLeftProgram>
 */
class HandleAnnounceCollaboratorLeftProgram implements CanHandleTask
{
    public function __construct(
        protected EventStrategy $events,
        protected LeaveAnnouncer $leaves
    ) {
    }

    /**
     * @param AnnounceCollaboratorLeftProgram $task
     */
    public function handle(Task $task): void
    {
        if ($task->token === null) {
            $this->events->broadcast(new CollaboratorRemovedFromProgram($task->collaboratorId, $task->programId, $task->actorId));

            return;
        }

        $this->leaves->announceChanges(
            [new MembershipChange(MembershipPlace::program($task->programId), [$task->collaboratorId => MembershipOutcome::Removed], $task->token)],
            MembershipCause::person($task->actorId)
        );
    }
}
