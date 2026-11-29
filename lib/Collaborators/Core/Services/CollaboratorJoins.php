<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorAddedToDistributor;
use Siren\Collaborators\Core\Events\CollaboratorAddedToProgram;
use Siren\Collaborators\Core\Events\CollaboratorJoined;
use Siren\Collaborators\Core\Events\CollaboratorJoinedWhileNotActive;
use Siren\Collaborators\Core\Events\CollaboratorMembershipsNaming;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\CollaboratorMemberships;
use Siren\Collaborators\Core\Models\CollaboratorsPrograms;
use Siren\Collaborators\Core\Models\MembershipCause;

/**
 * Announces what an action added a collaborator to.
 *
 * Every path that adds programs, distributors or collaborator groups ends
 * here, in one of two ways. A path that writes memberships in several
 * places, such as an edit of the collaborator whose listeners bind each
 * kind, takes a {@see snapshot()} before it starts and calls
 * {@see announceSince()} when it is done. A path that knows what it added,
 * such as adding members to one group, calls {@see announceGained()}.
 *
 * Either way, each program and distributor gained raises
 * {@see CollaboratorAddedToProgram} or {@see CollaboratorAddedToDistributor},
 * which write the activity on the collaborator and on the record they
 * joined. Groups write their own activity as members are added. When the
 * collaborator was active before the action and still is,
 * {@see CollaboratorJoined} follows, once, listing everything gained. When
 * they are of any other status but the Trash, before and after,
 * {@see CollaboratorJoinedWhileNotActive} follows instead, which only
 * enrollers hear, so an enroller acts on them (AE93) while the emails,
 * notices and webhook of a join stay for active collaborators. A person in
 * the Trash, or made active in the action, raises neither.
 *
 * An action that adds nothing new announces nothing, so repeating it raises
 * nothing.
 *
 * A queued join is the exception. Its task may run again after a failure,
 * and each try announces again: the activity note is written again, the
 * `collaborator.joined` webhook goes again and the enrollers engine sees the
 * join again. Each try's {@see CollaboratorJoined} carries the task's
 * happening id, so rule emails and notices queue once, the webhook carries
 * the id for a receiver to drop a repeat, and the engine must dedupe on the
 * happening key (a claim in the note). The repeated activity note is accepted (N921).
 *
 * Each announcement names what added them, as the path's ledger calls name
 * it, and {@see CollaboratorJoined} carries it. A path that names none
 * announces an unknown cause.
 */
class CollaboratorJoins
{
    public function __construct(
        protected CollaboratorDatastore $collaborators,
        protected CollaboratorsProgramsDatastore $programs,
        protected EventStrategy $events,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * What the collaborator belongs to now, or null when they cannot be read.
     */
    public function snapshot(int $collaboratorId): ?CollaboratorMemberships
    {
        try {
            $collaborator = $this->collaborators->find($collaboratorId);

            if (!$collaborator instanceof Collaborator) {
                return null;
            }

            /** @var CollaboratorsPrograms[] $bindings */
            $bindings = $this->programs->andWhere([
                ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ]);
        } catch (RecordNotFoundException $e) {
            return null;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'What a collaborator belongs to could not be read.');

            return null;
        }

        $held = new CollaboratorMembershipsNaming($collaboratorId);
        $this->events->broadcast($held);

        return new CollaboratorMemberships(
            $collaboratorId,
            (string) $collaborator->getStatus(),
            self::ids(array_map(static fn(CollaboratorsPrograms $binding): int => $binding->getProgramId(), $bindings)),
            self::ids($held->getIds(CollaboratorMembershipsNaming::DISTRIBUTORS)),
            self::ids($held->getIds(CollaboratorMembershipsNaming::GROUPS))
        );
    }

    /**
     * Announces what the collaborator gained since the snapshot was taken.
     *
     * The joined event carries $cause, or unknown when it is null.
     */
    public function announceSince(?CollaboratorMemberships $before, ?MembershipCause $cause = null): ?CollaboratorJoined
    {
        if ($before === null) {
            return null;
        }

        $after = $this->snapshot($before->collaboratorId);

        if ($after === null) {
            return null;
        }

        return $this->announce(
            $before->collaboratorId,
            array_values(array_diff($after->programIds, $before->programIds)),
            array_values(array_diff($after->distributorIds, $before->distributorIds)),
            array_values(array_diff($after->groupIds, $before->groupIds)),
            $before->status,
            null,
            $cause
        );
    }

    /**
     * Announces what a collaborator just created holds, since everything a
     * new collaborator holds is new to them. A manager who makes someone
     * with programs, distributors or groups already picked has added them
     * to those, as an edit a moment later would. Call it once the create's
     * listeners have bound every place.
     *
     * Someone created pending, or otherwise not active, joins what they
     * were made with as {@see CollaboratorJoinedWhileNotActive}, which only
     * enrollers hear.
     *
     * The joined event carries $cause, or unknown when it is null.
     */
    public function announceCreated(int $collaboratorId, ?MembershipCause $cause = null): ?CollaboratorJoined
    {
        $now = $this->snapshot($collaboratorId);

        if ($now === null) {
            return null;
        }

        return $this->announce($collaboratorId, $now->programIds, $now->distributorIds, $now->groupIds, null, null, $cause);
    }

    /**
     * Announces what an action added the collaborator to, when the action
     * knows. Pass only what is new to them.
     *
     * A caller that may run again for the same action, such as a queued
     * task, passes the action's `$happeningId`. The {@see CollaboratorJoined}
     * this raises carries exactly that id, so each run raises the same
     * happening. Null gives the event a fresh one (RB1B-9,
     * QueuedJoinedHappeningTest and QueuedJoinedHappeningFlowTest).
     *
     * The joined event carries $cause, or unknown when it is null. The
     * enrollers engine passes its enroller and chain depth, so a chain
     * through a join keeps its depth.
     *
     * @param int[] $programIds
     * @param int[] $distributorIds
     * @param int[] $groupIds
     */
    public function announceGained(int $collaboratorId, array $programIds = [], array $distributorIds = [], array $groupIds = [], ?string $happeningId = null, ?MembershipCause $cause = null): ?CollaboratorJoined
    {
        return $this->announce($collaboratorId, self::ids($programIds), self::ids($distributorIds), self::ids($groupIds), null, $happeningId, $cause);
    }

    /**
     * @param list<int> $programIds
     * @param list<int> $distributorIds
     * @param list<int> $groupIds
     * @param string|null $statusBefore The status before the action, when known. Unknown means it did not change.
     * @param string|null $happeningId The id the joined event carries. Null for a fresh one.
     * @param MembershipCause|null $cause What added them, which the joined event carries. Null reads as unknown.
     */
    protected function announce(int $collaboratorId, array $programIds, array $distributorIds, array $groupIds, ?string $statusBefore, ?string $happeningId = null, ?MembershipCause $cause = null): ?CollaboratorJoined
    {
        if ($programIds === [] && $distributorIds === [] && $groupIds === []) {
            return null;
        }

        foreach ($programIds as $programId) {
            $this->events->broadcast(new CollaboratorAddedToProgram($collaboratorId, $programId));
        }

        foreach ($distributorIds as $distributorId) {
            $this->events->broadcast(new CollaboratorAddedToDistributor($collaboratorId, $distributorId));
        }

        try {
            $collaborator = $this->collaborators->find($collaboratorId);
        } catch (RecordNotFoundException $e) {
            return null;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'What a collaborator joined could not be announced.');

            return null;
        }

        if (!$collaborator instanceof Collaborator) {
            return null;
        }

        $status = (string) $collaborator->getStatus();
        $before = $statusBefore ?? $status;

        // A record in the Trash joins nothing. Someone who becomes active in
        // the same action hears it from their approval.
        if ($status === CollaboratorAvailabilityService::TRASHED || $before === CollaboratorAvailabilityService::TRASHED || ($status === 'active' && $before !== 'active')) {
            return null;
        }

        // Anyone else has joined. Only an active collaborator's join is told
        // to anyone. Everyone else's reaches enrollers alone, so an enroller
        // acts on a person of any status but the Trash.
        if ($status !== 'active') {
            $this->events->broadcast(new CollaboratorJoinedWhileNotActive($collaborator, $programIds, $distributorIds, $groupIds, $happeningId, $cause));

            return null;
        }

        $joined = new CollaboratorJoined($collaborator, $programIds, $distributorIds, $groupIds, $happeningId, $cause);
        $this->events->broadcast($joined);

        return $joined;
    }

    /**
     * Positive ids, each once, in order.
     *
     * @param array<mixed> $ids
     * @return list<int>
     */
    protected static function ids(array $ids): array
    {
        $clean = [];

        foreach ($ids as $id) {
            $id = (int) $id;

            if ($id > 0) {
                $clean[$id] = $id;
            }
        }

        return array_values($clean);
    }
}
