<?php

namespace Siren\Programs\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Core\Service\Services\ExistingRecords;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Services\ProgramAvailabilityService;
use Siren\Recipes\Core\Interfaces\RecipeVariableType;
use Siren\Recipes\Core\Models\RecipeVariables;

/**
 * A recipe variable that stands for a program the site already has, type
 * `{@see RecipeVariables::TYPE_PROGRAM}`. Lookups go through the program
 * datastore's own scoped read path, as {@see ExistingRecords} does, so they
 * carry the caller's scope.
 *
 * A program in the trash, status `deleted`
 * ({@see \Siren\Programs\Core\Services\ProgramAvailabilityService::TRASHED}),
 * is no answer, the same as one deleted for good. Every other status is an
 * answer: `active`, `inactive` (the editor's paused), `pending` and `draft`,
 * the statuses the distributor editor's program limit picker lists
 * (`PROGRAM_STATUS` in useDistributorEditorData.ts). A limit on a paused or
 * draft program counts its sales once it runs again or goes live, as a limit
 * the editor saves does.
 */
class ProgramRecipeVariableType implements RecipeVariableType
{
    /** Ids per lookup query, so one import never builds an oversized IN list. */
    protected const CHUNK_SIZE = 200;

    public function __construct(
        protected ProgramDatastore $records,
        protected ExistingRecords $existing
    ) {
    }

    public static function getId(): string
    {
        return RecipeVariables::TYPE_PROGRAM;
    }

    public function getNoun(): string
    {
        return 'program';
    }

    /**
     * One scoped `andWhere` on the program datastore per 200 ids, `id IN`
     * the ids and `status != deleted`, so a trashed program is left out.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    public function existingIds(array $ids): array
    {
        $found = [];

        foreach ($this->programsWithIds($ids, [['column' => 'status', 'operator' => '!=', 'value' => ProgramAvailabilityService::TRASHED]]) as $program) {
            $found[$program->getId()] = true;
        }

        return array_values(array_filter($ids, static fn(int $id): bool => isset($found[$id])));
    }

    /**
     * @param list<int> $ids
     * @return array<int, string>
     */
    public function namesOf(array $ids): array
    {
        $names = [];

        foreach ($this->programsWithIds($ids) as $program) {
            $names[$program->getId()] = (string) $program->getName();
        }

        return $names;
    }

    /**
     * The programs the ids name in the caller's scope, read with one scoped
     * `andWhere` per {@see CHUNK_SIZE} ids, `id IN` the chunk plus any
     * further conditions.
     *
     * @param list<int> $ids
     * @param list<array{column: string, operator: string, value: mixed}> $conditions
     * @return list<Program>
     * @throws DatastoreErrorException When the lookup itself fails.
     */
    protected function programsWithIds(array $ids, array $conditions = []): array
    {
        $programs = [];

        foreach (array_chunk(array_values(array_unique($ids)), self::CHUNK_SIZE) as $chunk) {
            $where = array_merge([['column' => 'id', 'operator' => 'IN', 'value' => $chunk]], $conditions);

            foreach ($this->records->andWhere($where) as $program) {
                if ($program instanceof Program) {
                    $programs[] = $program;
                }
            }
        }

        return $programs;
    }
}
