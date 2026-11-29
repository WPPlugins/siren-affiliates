<?php

namespace Siren\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\HasSingleIntIdentity;
use Siren\Core\Interfaces\RecordsAwaitingCutover;

/**
 * The one check a job that acts on its own asks before it changes records a
 * store's move may have copied: which of them the store's site still owns.
 *
 * Between a store's first copy and its cutover the site runs the store. A
 * sweep on Siren Cloud that completed, expired or reminded about one of its
 * records would act a second time beside the site, and the next run of the
 * move could put the record back as the site holds it. So a sweep reads its
 * records as it always has and passes them through {@see leaveOut()} before
 * it acts. A record no store's move copied, and one whose store has cut
 * over, comes back. On WordPress nothing waits, so everything comes back.
 */
class RecordsTheSiteOwns
{
    public function __construct(protected RecordsAwaitingCutover $cutover)
    {
    }

    /**
     * The records given, in the order given, less those a store's move copied
     * while that store has not cut over. One read when there are records.
     *
     * @template T of HasSingleIntIdentity
     * @param string $entity The migration entity the records are, such as `distribution`.
     * @param array<int|string, T> $records
     * @return list<T>
     * @throws DatastoreErrorException When the cutovers can't be read, so the caller acts on none.
     */
    public function leaveOut(string $entity, array $records): array
    {
        $records = array_values($records);

        if ($records === []) {
            return [];
        }

        $waiting = array_flip($this->cutover->awaitingCutover($entity, array_map(static fn (HasSingleIntIdentity $record): int => $record->getId(), $records)));

        if ($waiting === []) {
            return $records;
        }

        return array_values(array_filter($records, static fn (HasSingleIntIdentity $record): bool => !isset($waiting[$record->getId()])));
    }
}
