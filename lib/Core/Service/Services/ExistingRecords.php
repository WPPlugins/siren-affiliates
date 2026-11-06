<?php

namespace Siren\Core\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DataModel;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;

/**
 * Answers one question for every route that is handed the id of another
 * record: which of these ids are records the caller may act on?
 *
 * The lookup goes through the datastore's own read path, so it carries the
 * same scope as any other read. On the SaaS that is the caller's organization
 * and, for property-anchored tables, the properties the caller may see. An id
 * that belongs to another organization is reported exactly like an id that
 * does not exist.
 *
 * @see \Siren\Core\Service\Middlewares\ReferencedRecordsMiddleware Rejects a write that names a missing record.
 * @see \Siren\Core\Service\Middlewares\BulkIdsMiddleware Drops missing ids before a bulk action runs.
 */
class ExistingRecords
{
    /** Ids per lookup query, so one request never builds an oversized IN list. */
    private const CHUNK_SIZE = 200;

    /**
     * Turns raw request values into positive integer ids.
     *
     * @param array<mixed> $values
     * @return int[]|null The ids in request order with repeats removed, or null
     *                    when any value is not a positive whole number.
     */
    public function normalizeIds(array $values): ?array
    {
        $ids = [];

        foreach ($values as $value) {
            if (is_int($value) && $value > 0) {
                $ids[$value] = $value;
                continue;
            }

            if (is_string($value) && $value !== '' && ctype_digit($value) && (int) $value > 0) {
                $ids[(int) $value] = (int) $value;
                continue;
            }

            return null;
        }

        return array_values($ids);
    }

    /**
     * The ids that resolve to a record in the caller's scope, in the order given.
     *
     * @param int[] $ids Positive integer ids, as returned by {@see normalizeIds()}.
     * @return int[]
     * @throws DatastoreErrorException When the lookup itself fails.
     */
    public function existingIds(DatastoreHasPrimaryKey $datastore, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $found = [];

        foreach (array_chunk($ids, self::CHUNK_SIZE) as $chunk) {
            foreach ($this->lookUp($datastore, $chunk) as $id) {
                $found[$id] = true;
            }
        }

        return array_values(array_filter($ids, static fn(int $id): bool => isset($found[$id])));
    }

    /**
     * The ids that do not resolve to a record in the caller's scope.
     *
     * @param int[] $ids
     * @return int[]
     * @throws DatastoreErrorException When the lookup itself fails.
     */
    public function missingIds(DatastoreHasPrimaryKey $datastore, array $ids): array
    {
        return array_values(array_diff($ids, $this->existingIds($datastore, $ids)));
    }

    /**
     * @param int[] $ids
     * @return int[]
     * @throws DatastoreErrorException
     */
    private function lookUp(DatastoreHasPrimaryKey $datastore, array $ids): array
    {
        // A where() read carries the whole scope in one query. A datastore
        // without one falls back to find(), which is scoped the same way.
        if ($datastore instanceof DatastoreHasWhere) {
            try {
                $models = $datastore->where([
                    ['type' => 'AND', 'clauses' => [['column' => 'id', 'operator' => 'IN', 'value' => $ids]]],
                ]);
            } catch (RecordNotFoundException $e) {
                return [];
            }

            $found = [];
            /** @var array<int, mixed> $models */
            foreach ($models as $model) {
                $id = $this->idOf($model);

                if ($id !== null) {
                    $found[] = $id;
                }
            }

            return $found;
        }

        $found = [];
        foreach ($ids as $id) {
            try {
                $datastore->find($id);
                $found[] = $id;
            } catch (RecordNotFoundException $e) {
                // Not in scope.
            }
        }

        return $found;
    }

    /**
     * The id of a record the lookup returned.
     *
     * A model that declares a single int identity reports its id directly.
     * One that only uses the trait still carries `id` in its identity, so a
     * missing declaration cannot make every record look absent and turn a
     * bulk action into one that changes nothing.
     */
    private function idOf(mixed $model): ?int
    {
        if ($model instanceof HasSingleIntIdentity) {
            return $model->getId();
        }

        if ($model instanceof DataModel) {
            $id = $model->getIdentity()['id'] ?? null;

            return is_numeric($id) ? (int) $id : null;
        }

        return null;
    }
}
