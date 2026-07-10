<?php

namespace Siren\Mappings\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;

/**
 * Centralizes the "replace the set of mappings matching some criteria" operation shared by
 * product/course/field admin services across WordPress integrations and the opportunity
 * collaborator binding service. All of them previously ran a `deleteWhere()` followed by a
 * loop of `create()` calls; this service consolidates the idiom so behaviour stays consistent
 * (notably swallowing `DuplicateEntryException` from races with concurrent writers).
 *
 * Behaviour-change note for migrating callers: in two existing call sites — the LearnDash and
 * LifterLMS course-author admins — the legacy code early-returned on `RecordNotFoundException`
 * when the post author wasn't a Siren collaborator, leaving any prior course mapping intact.
 * After consolidation onto this service, those call sites fall through to `replaceSet([])`
 * instead, which clears the prior mapping. The new behaviour is intentional (an unmapped
 * author should not keep stale attribution on the course), but it's a real change for
 * existing data — flagged here so future consumers know what `replaceSet([])` does.
 */
class MappingSetService
{
    protected MappingDatastore $mappings;

    public function __construct(MappingDatastore $mappings)
    {
        $this->mappings = $mappings;
    }

    /**
     * Deletes all mappings matching `$where`, then creates each mapping in `$mappingsToCreate`.
     *
     * `DuplicateEntryException` is swallowed on create to survive two concrete races:
     *   1. Two admins submitting overlapping sets back-to-back (one's delete runs between
     *      the other's delete and first create).
     *   2. An auto-binding runtime action (e.g. `BindCollaboratorToOpportunity` registered
     *      to the post-conversion-action registry) firing on the same opportunity at the
     *      same instant as an admin replaceSet.
     * In both cases the row we wanted to create already exists by the time we check — the
     * final table state is still what the caller asked for, so silent recovery is correct.
     *
     * @param array<int, array{column: string, operator: string, value: mixed}> $where
     * @param array<int, array<string, mixed>> $mappingsToCreate
     * @throws DatastoreErrorException
     */
    public function replaceSet(array $where, array $mappingsToCreate): void
    {
        $this->mappings->deleteWhere($where);

        foreach ($mappingsToCreate as $mapping) {
            try {
                $this->mappings->create($mapping);
            } catch (DuplicateEntryException $e) {
                // See class docblock for the two concrete race scenarios this catches.
            }
        }
    }

    /**
     * Idempotently inserts a single mapping. The unique-index race recovery is the same as
     * `replaceSet` — if the row already exists, the call is a no-op rather than an error.
     * Callers that need single-row attribution writes (e.g. the auto-bind post-conversion
     * action) go through this instead of `replaceSet([], [$mapping])` so the intent reads
     * cleanly at the call site.
     *
     * @param array<string, mixed> $mapping
     * @return void
     * @throws DatastoreErrorException
     * @see \Siren\Mappings\Core\Services\MappingSetService::replaceSet
     */
    public function createIfMissing(array $mapping): void
    {
        try {
            $this->mappings->create($mapping);
        } catch (DuplicateEntryException $e) {
            // Mapping already exists — idempotent.
        }
    }
}
