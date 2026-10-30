<?php

namespace Siren\Properties\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Properties\Core\Datastores\ProgramProperty\Interfaces\ProgramPropertyDatastore;
use Siren\Properties\Core\Events\ProgramAddedToProperty;
use Siren\Properties\Core\Events\ProgramRemovedFromProperty;
use Siren\Properties\Core\Models\ProgramProperty;

/**
 * Declares and queries which properties a program is eligible to run on.
 *
 * The rule mirrors every other property scope:
 *
 *  - NO rows for a program  → unscoped (runs on every property in the org).
 *  - ANY rows for a program → eligible only on those properties.
 *
 * This is the program's ELIGIBILITY dimension, distinct from the ORIGIN property
 * stamped on each engagement. A program can span many properties and calculate
 * multi-channel, while {@see isEligibleForProperty} keeps activity that
 * originated on a property the program doesn't run on from ever creating an
 * engagement for it (anti-cross-pollination).
 *
 * All reads/writes run through the tenant-scoped datastore, so every query is
 * bound to the current org. Mutations resolve target row ids from a scoped read
 * and delete by id, never by an unscoped deleteWhere.
 */
class ProgramPropertyService
{
    protected ProgramPropertyDatastore $eligibility;

    protected ?EventStrategy $events;

    public function __construct(ProgramPropertyDatastore $eligibility, ?EventStrategy $events = null)
    {
        $this->eligibility = $eligibility;
        $this->events = $events;
    }

    /**
     * The property ids a program is eligible on, or null when unscoped.
     *
     * @return int[]|null Null = unscoped (runs everywhere); a list = only those.
     * @throws DatastoreErrorException
     */
    public function eligiblePropertiesFor(int $programId): ?array
    {
        $rows = $this->rowsFor($programId);

        if (empty($rows)) {
            return null;
        }

        return array_values(array_unique(array_map(
            static fn(ProgramProperty $row): int => $row->getPropertyId(),
            $rows
        )));
    }

    /**
     * Every program in the current org that is limited to some properties,
     * with the property ids it runs on. A program missing here runs on every
     * property.
     *
     * @return array<int, int[]> Property ids, keyed by program id.
     * @throws DatastoreErrorException
     */
    public function limitedPrograms(): array
    {
        $limited = [];

        /** @var array<int, mixed> $rows */
        $rows = $this->eligibility->andWhere([]);

        foreach ($rows as $row) {
            if (!$row instanceof ProgramProperty) {
                continue;
            }

            $limited[$row->getProgramId()][] = $row->getPropertyId();
        }

        return array_map(static fn(array $ids): array => array_values(array_unique($ids)), $limited);
    }

    /**
     * Whether a program may run on the given origin property.
     *
     * An unscoped program (no rows) runs everywhere. A null origin property —
     * activity with no property stamp (org-wide ingest) — is always allowed;
     * there is nothing to exclude it on, and dropping it would silently swallow
     * legitimate engagements.
     *
     * @throws DatastoreErrorException
     */
    public function isEligibleForProperty(int $programId, ?int $propertyId): bool
    {
        $scope = $this->eligiblePropertiesFor($programId);

        if ($scope === null || $propertyId === null) {
            return true;
        }

        return in_array($propertyId, $scope, true);
    }

    /**
     * Replaces a program's eligibility set wholesale.
     *
     * An empty list clears all rows — restoring unscoped (runs-everywhere).
     * Idempotent: rows already present are left untouched.
     *
     * Each Property the program leaves or joins is announced after its row is
     * written ({@see ProgramRemovedFromProperty}, {@see ProgramAddedToProperty}).
     *
     * @param int[] $propertyIds
     * @throws DatastoreErrorException
     */
    public function setFor(int $programId, array $propertyIds): void
    {
        $desired = array_values(array_unique(array_map('intval', $propertyIds)));

        $existing = [];
        foreach ($this->rowsFor($programId) as $row) {
            $existing[$row->getPropertyId()] = $row->getId();
        }

        foreach ($existing as $propertyId => $rowId) {
            if (!in_array($propertyId, $desired, true)) {
                $this->eligibility->delete($rowId);
                $this->events?->broadcast(new ProgramRemovedFromProperty($programId, $propertyId));
            }
        }

        foreach ($desired as $propertyId) {
            if (!array_key_exists($propertyId, $existing)) {
                $this->eligibility->create([
                    'programId' => $programId,
                    'propertyId' => $propertyId,
                ]);
                $this->events?->broadcast(new ProgramAddedToProperty($programId, $propertyId));
            }
        }
    }

    /**
     * All eligibility rows for a program in the current org.
     *
     * @return ProgramProperty[]
     * @throws DatastoreErrorException
     */
    protected function rowsFor(int $programId): array
    {
        $rows = $this->eligibility->where([
            [
                'type' => 'AND',
                'clauses' => [
                    ['column' => 'programId', 'operator' => '=', 'value' => $programId],
                ],
            ],
        ]);

        return array_values(array_filter(
            $rows,
            static fn($row): bool => $row instanceof ProgramProperty
        ));
    }
}
