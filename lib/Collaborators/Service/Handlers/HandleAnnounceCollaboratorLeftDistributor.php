<?php

namespace Siren\Collaborators\Service\Handlers;

use Siren\Vendor\PHPNomad\Tasks\Interfaces\CanHandleTask;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;
use Siren\Collaborators\Core\Enums\MembershipOutcome;
use Siren\Collaborators\Core\Interfaces\LeaveAnnouncer;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipChange;
use Siren\Collaborators\Core\Models\MembershipPlace;
use Siren\Collaborators\Core\Tasks\AnnounceCollaboratorLeftDistributor;

/**
 * Raises what a collaborator leaving a distributor sets off, from the queue.
 *
 * It hands the removal the task carries to the {@see LeaveAnnouncer}, in the
 * name of the member the task kept. The announcer raises the removal event
 * and one leave keyed by the save, the same on every retry, when the person
 * is not still in the distributor another way.
 *
 * Anything this throws leaves the task to the queue, which tries it again
 * after a wait and keeps it as failed when the tries run out.
 *
 * @implements CanHandleTask<AnnounceCollaboratorLeftDistributor>
 */
class HandleAnnounceCollaboratorLeftDistributor implements CanHandleTask
{
    public function __construct(protected LeaveAnnouncer $leaves)
    {
    }

    /**
     * @param AnnounceCollaboratorLeftDistributor $task
     */
    public function handle(Task $task): void
    {
        $this->leaves->announceChanges(
            [new MembershipChange(MembershipPlace::distributor($task->distributorId), [$task->collaboratorId => MembershipOutcome::Removed], $task->token)],
            MembershipCause::person($task->actorId)
        );
    }
}
