<?php

namespace Siren\Collaborators\Service\Handlers;

use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Services\CollaboratorJoins;
use Siren\Collaborators\Core\Tasks\AnnounceCollaboratorJoinedDistributor;

/**
 * Raises what a collaborator joining a distributor sets off, from the queue.
 *
 * The join names the member who saved, the member the task kept, as its
 * cause, the same cause the save gave the ledger for the hold it opened.
 *
 * Anything this throws leaves the task to the queue, which tries it again
 * after a wait and keeps it as failed when the tries run out.
 *
 * It passes the task's `happeningId` to {@see CollaboratorJoins::announceGained()},
 * so every try raises the same happening, as a program's join does (RB1B-9).
 *
 * @implements CanHandleTask<AnnounceCollaboratorJoinedDistributor>
 */
class HandleAnnounceCollaboratorJoinedDistributor implements CanHandleTask
{
    public function __construct(protected CollaboratorJoins $joins)
    {
    }

    /**
     * @param AnnounceCollaboratorJoinedDistributor $task
     */
    public function handle(Task $task): void
    {
        $this->joins->announceGained($task->collaboratorId, [], [$task->distributorId], [], $task->happeningId, MembershipCause::person($task->actorId));
    }
}
