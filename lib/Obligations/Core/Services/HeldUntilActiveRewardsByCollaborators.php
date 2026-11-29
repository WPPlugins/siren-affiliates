<?php

namespace Siren\Obligations\Core\Services;

use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Services\CollaboratorAvailabilityService;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Interfaces\HeldUntilActiveRewards;
use Siren\Obligations\Core\Models\Obligation;

/**
 * The rewards that wait for their collaborator to be active, read through
 * the datastores, for a site whose records live on Siren Cloud and so has
 * no tables to query. It reads the ids of the people on their way in, then
 * their rewards.
 */
class HeldUntilActiveRewardsByCollaborators implements HeldUntilActiveRewards
{
    public function __construct(
        protected CollaboratorDatastore $collaborators,
        protected ObligationDatastore $obligations
    ) {
    }

    /** @inheritDoc */
    public function ids(array $conditions, int $limit, int $offset, string $orderBy, string $order): array
    {
        $conditions = $this->conditions($conditions);

        if ($conditions === null) {
            return [];
        }

        // A datastore takes a limit and an offset of one or more, or none.
        // A page holds at least one row, as the database query reads it,
        // and the first page has no offset.
        /** @var list<Obligation> $rewards */
        $rewards = $this->obligations->where($conditions, max(1, $limit), $offset > 0 ? $offset : null, $orderBy, $order);

        return array_map(static fn(Obligation $reward): int => $reward->getId(), $rewards);
    }

    /** @inheritDoc */
    public function count(array $conditions): int
    {
        $conditions = $this->conditions($conditions);

        return $conditions === null ? 0 : $this->obligations->countWhere($conditions);
    }

    /**
     * @param array<mixed> $conditions
     * @return array<mixed>|null Null when nobody is on their way in.
     */
    protected function conditions(array $conditions): ?array
    {
        $ids = $this->collaborators->idsWhere([
            ['column' => 'status', 'operator' => 'IN', 'value' => CollaboratorAvailabilityService::ON_THEIR_WAY_IN],
        ]);

        if ($ids === []) {
            return null;
        }

        $conditions[] = ['type' => 'AND', 'clauses' => [['column' => 'status', 'operator' => 'IN', 'value' => HeldUntilActive::OWED]]];
        $conditions[] = ['type' => 'AND', 'clauses' => [['column' => 'collaboratorId', 'operator' => 'IN', 'value' => $ids]]];

        return $conditions;
    }
}
