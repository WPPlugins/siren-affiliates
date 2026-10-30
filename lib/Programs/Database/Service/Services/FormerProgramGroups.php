<?php

namespace Siren\Programs\Database\Service\Services;

use Siren\Vendor\PHPNomad\Database\Interfaces\QueryBuilder;
use Siren\Vendor\PHPNomad\Database\Interfaces\QueryStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\Table;
use Siren\Vendor\PHPNomad\Database\Interfaces\TableExistsStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Programs\Database\Service\Datastores\ReleasedProgramGroups\ReleasedProgramGroupsTable;
use Siren\Programs\Database\Service\Datastores\ReleasedProgramGroups\ReleasedProgramsProgramGroupsTable;

/**
 * The program groups a released Lite build left on a store, read where the
 * edition no longer ships program groups.
 *
 * In a group only one program paid on a sale. Without groups every engaged
 * program pays, so a group of two or more programs is something the admin
 * has to know about.
 */
class FormerProgramGroups
{
    public function __construct(
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected ReleasedProgramGroupsTable $groups,
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected ReleasedProgramsProgramGroupsTable $memberships,
        protected TableExistsStrategy $tables,
        protected QueryBuilder $queryBuilder,
        protected QueryStrategy $queryStrategy
    ) {
    }

    /**
     * Each former group that held two or more programs.
     *
     * @return list<array{groupId: int, name: string, programIds: list<int>}>
     * @throws DatastoreErrorException
     */
    public function withSeveralPrograms(): array
    {
        if (!$this->tables->exists($this->memberships->getName())) {
            return [];
        }

        $programsByGroup = [];

        foreach ($this->rows($this->memberships, ['programId', 'groupId']) as $row) {
            $programsByGroup[(int) $row['groupId']][] = (int) $row['programId'];
        }

        $names = [];

        if ($this->tables->exists($this->groups->getName())) {
            foreach ($this->rows($this->groups, ['id', 'name']) as $row) {
                $names[(int) $row['id']] = (string) $row['name'];
            }
        }

        ksort($programsByGroup);
        $groups = [];

        foreach ($programsByGroup as $groupId => $programIds) {
            if (count($programIds) < 2) {
                continue;
            }

            sort($programIds);
            $groups[] = ['groupId' => $groupId, 'name' => $names[$groupId] ?? '', 'programIds' => $programIds];
        }

        return $groups;
    }

    /**
     * @param list<string> $columns
     * @return list<array<string, mixed>>
     * @throws DatastoreErrorException
     */
    protected function rows(Table $table, array $columns): array
    {
        try {
            /** @phpstan-ignore phpnomad.database.scope, phpnomad.database.scope, phpnomad.database.scope, phpnomad.database.scope */
            $query = $this->queryBuilder->reset()->useTable($table)->select(...$columns)->from($table);

            /** @phpstan-ignore phpnomad.database.scope */
            return array_values($this->queryStrategy->query($query));
        } catch (RecordNotFoundException $e) {
            return [];
        } finally {
            /** @phpstan-ignore phpnomad.database.scope */
            $this->queryBuilder->reset();
        }
    }
}
