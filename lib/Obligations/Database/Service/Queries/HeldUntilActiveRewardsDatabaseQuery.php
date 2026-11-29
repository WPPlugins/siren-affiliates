<?php

namespace Siren\Obligations\Database\Service\Queries;

use Siren\Collaborators\Core\Services\CollaboratorAvailabilityService;
use Siren\Collaborators\Database\Service\Datastores\Collaborator\CollaboratorsTable;
use Siren\Obligations\Core\Interfaces\HeldUntilActiveRewards;
use Siren\Obligations\Core\Services\HeldUntilActive;
use Siren\Obligations\Database\Service\Datastores\Obligation\ObligationsTable;
use Siren\Reporting\Database\Service\Queries\ScopedTables;

/**
 * The rewards that wait for their collaborator to be active, read in one
 * query each for the page and the count.
 *
 * The page reads, with each table kept to the current organization by
 * {@see ScopedTables}:
 *
 *     SELECT reward.id AS id
 *     FROM (SELECT ... FROM obligations WHERE <scope> AND <the list's filters>
 *           AND status IN ('draft', 'approved')) AS reward
 *     WHERE reward.collaboratorId IN (
 *         SELECT person.id FROM (SELECT id FROM collaborators WHERE <scope>
 *             AND status IN ('unvalidated', 'pending', 'invited')) AS person)
 *     ORDER BY reward.<column> <order>, reward.id <order>
 *     LIMIT <number> OFFSET <offset>
 *
 * and the count is the same with `COUNT(*)` and no order or limit.
 */
class HeldUntilActiveRewardsDatabaseQuery implements HeldUntilActiveRewards
{
    public function __construct(
        protected ScopedTables $tables,
        /** @phpstan-ignore phpnomad.database.concreteTableHint (the SQL reads these tables, not their datastores) */
        protected ObligationsTable $obligations,
        /** @phpstan-ignore phpnomad.database.concreteTableHint (the SQL reads these tables, not their datastores) */
        protected CollaboratorsTable $collaborators
    ) {
    }

    /** @inheritDoc */
    public function ids(array $conditions, int $limit, int $offset, string $orderBy, string $order): array
    {
        $column = $this->sortable($orderBy);
        $direction = strtoupper($order) === 'ASC' ? 'ASC' : 'DESC';
        $columns = array_values(array_unique(['id', 'collaboratorId', $column]));
        $limit = max(1, $limit);
        $offset = max(0, $offset);

        $rows = $this->tables->rows(
            "SELECT reward.id AS id FROM {$this->rewards($conditions, $columns)} AS reward
            WHERE {$this->waiting()}
            ORDER BY reward.$column $direction, reward.id $direction
            LIMIT $limit OFFSET $offset"
        );

        return array_map(static fn(array $row): int => (int) $row['id'], $rows);
    }

    /** @inheritDoc */
    public function count(array $conditions): int
    {
        $rows = $this->tables->rows(
            "SELECT COUNT(*) AS total FROM {$this->rewards($conditions, ['id', 'collaboratorId'])} AS reward
            WHERE {$this->waiting()}"
        );

        return (int) ($rows[0]['total'] ?? 0);
    }

    /**
     * @param array<mixed> $conditions
     * @param list<string> $columns
     */
    protected function rewards(array $conditions, array $columns): string
    {
        $conditions[] = ['type' => 'AND', 'clauses' => [['column' => 'status', 'operator' => 'IN', 'value' => HeldUntilActive::OWED]]];

        return $this->tables->from($this->obligations, $columns, $conditions);
    }

    /** The reward's collaborator is on their way in. */
    protected function waiting(): string
    {
        $people = $this->tables->from($this->collaborators, ['id'], [
            ['type' => 'AND', 'clauses' => [['column' => 'status', 'operator' => 'IN', 'value' => CollaboratorAvailabilityService::ON_THEIR_WAY_IN]]],
        ]);

        return "reward.collaboratorId IN (SELECT person.id FROM $people AS person)";
    }

    /** A column of the rewards table to sort by, or `id`. */
    protected function sortable(string $orderBy): string
    {
        foreach ($this->obligations->getColumns() as $column) {
            if ($column->getName() === $orderBy) {
                return $orderBy;
            }
        }

        return 'id';
    }
}
