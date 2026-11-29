<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorRecordsMerging;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Services\CollaboratorActiveHistory;
use Siren\Core\Services\MovingIn;

/**
 * Records that a collaborator has been active, the moment a write makes them
 * active, and that a collaborator joined on their way in, the moment their
 * record is made ({@see CollaboratorActiveHistory}).
 *
 * It listens to the collaborators datastore's own record events, which every
 * write raises: `RecordCreated` for a collaborator made active or made on
 * their way in, and `RecordUpdated` whose data sets status `active`. A
 * failure is logged and never fails the write that raised it.
 *
 * Nothing is recorded as joining on the way in for a record moving in from a
 * store ({@see MovingIn}), since it did not join now.
 *
 * It also listens to {@see \Siren\Collaborators\Core\Events\CollaboratorStatusWritten},
 * and records that a person was turned away when a write moved them from a
 * status on their way in to `inactive` or `rejected`, or from `inactive` to
 * `rejected` ({@see CollaboratorActiveHistory::turnedAway()}). A restore
 * from the trash moves a person from the trash, so it records nothing.
 *
 * It also listens to {@see CollaboratorRecordsMerging}. A record that merges
 * into a collaborator brings its rewards with it. A survivor who is active
 * as the merge begins has been active, so it is remembered then. So is a
 * survivor taking over a record that has been active, such as a store's
 * record of a person who was active on the store, since the rewards it
 * brings were earned while active.
 *
 * @implements CanHandle<Event>
 */
class RememberCollaboratorWasActive implements CanHandle
{
    public function __construct(
        protected CollaboratorActiveHistory $history,
        protected LoggerStrategy $logger,
        protected CollaboratorDatastore $collaborators
    ) {
    }

    public function handle(Event $event): void
    {
        $turnedAway = CollaboratorActiveHistory::turnedAway($event);

        if ($turnedAway !== null) {
            if (!MovingIn::isRunning()) {
                try {
                    $this->history->rememberTurnedAway($turnedAway);
                } catch (\Throwable $e) {
                    $this->logger->error("Could not record that collaborator {$turnedAway} was turned away on their way in: {$e->getMessage()}", ['exception' => $e]);
                }
            }

            return;
        }

        $joined = CollaboratorActiveHistory::joinedOnTheWayIn($event);

        if ($joined !== null) {
            // A record moving in from a store did not join now. The move
            // records what it knows ({@see \Siren\Migration\Service\Services\MovedRecordFacts}).
            if (MovingIn::isRunning()) {
                return;
            }

            try {
                $this->history->rememberJoinedOnTheWayIn($joined);
            } catch (\Throwable $e) {
                $this->logger->error("Could not record that collaborator {$joined} joined on their way in: {$e->getMessage()}", ['exception' => $e]);
            }

            return;
        }

        $collaboratorId = $event instanceof CollaboratorRecordsMerging
            ? $this->activeSurvivorOf($event)
            : CollaboratorActiveHistory::madeActive($event);

        if ($collaboratorId === null) {
            return;
        }

        try {
            $this->history->remember($collaboratorId);
        } catch (\Throwable $e) {
            $this->logger->error("Could not record that collaborator {$collaboratorId} has been active: {$e->getMessage()}", ['exception' => $e]);
        }
    }

    /**
     * The survivor of the merge when it is active now, or when the record
     * merging into it has been active, else null.
     */
    protected function activeSurvivorOf(CollaboratorRecordsMerging $event): ?int
    {
        try {
            if ($this->history->wasActive($event->getFromId())) {
                return $event->getIntoId();
            }
        } catch (\Throwable $e) {
            $this->logger->error("Could not read whether collaborator {$event->getFromId()} has been active as a merge began: {$e->getMessage()}", ['exception' => $e]);
        }

        try {
            $survivor = $this->collaborators->find($event->getIntoId());
        } catch (\Throwable $e) {
            $this->logger->error("Could not read collaborator {$event->getIntoId()} as a merge began: {$e->getMessage()}", ['exception' => $e]);

            return null;
        }

        return $survivor instanceof Collaborator && $survivor->getStatus() === 'active' ? $survivor->getId() : null;
    }
}
