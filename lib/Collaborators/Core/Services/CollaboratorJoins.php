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
use Siren\Collaborators\Core\Events\CollaboratorMembershipsNaming;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\CollaboratorMemberships;
use Siren\Collaborators\Core\Models\CollaboratorsPrograms;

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
 * {@see CollaboratorJoined} follows, once, listing everything gained.
 *
 * An action that adds nothing new announces nothing, so repeating it raises
 * nothing.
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
     */
    public function announceSince(?CollaboratorMemberships $before): ?CollaboratorJoined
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
            $before->status
        );
    }

    /**
     * Announces what an action added the collaborator to, when the action
     * knows. Pass only what is new to them.
     *
     * @param int[] $programIds
     * @param int[] $distributorIds
     * @param int[] $groupIds
     */
    public function announceGained(int $collaboratorId, array $programIds = [], array $distributorIds = [], array $groupIds = []): ?CollaboratorJoined
    {
        return $this->announce($collaboratorId, self::ids($programIds), self::ids($distributorIds), self::ids($groupIds), null);
    }

    /**
     * @param list<int> $programIds
     * @param list<int> $distributorIds
     * @param list<int> $groupIds
     * @param string|null $statusBefore The status before the action, when known. Unknown means it did not change.
     */
    protected function announce(int $collaboratorId, array $programIds, array $distributorIds, array $groupIds, ?string $statusBefore): ?CollaboratorJoined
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

        // Only someone who was already a collaborator joins. An applicant
        // approved in the same action hears it from their approval.
        if (!$collaborator instanceof Collaborator || $collaborator->getStatus() !== 'active' || ($statusBefore ?? 'active') !== 'active') {
            return null;
        }

        $joined = new CollaboratorJoined($collaborator, $programIds, $distributorIds, $groupIds);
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
