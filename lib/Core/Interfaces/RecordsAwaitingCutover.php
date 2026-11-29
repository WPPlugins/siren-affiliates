<?php

namespace Siren\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * Which records a store's move to Siren Cloud copied while that store has
 * not cut over yet.
 *
 * Between a record's first copy and cutover the site owns it: the site's
 * own run, sweeps and engine act on it, and each run of the move brings
 * their changes across. Whatever acts on its own on Siren Cloud, such as the
 * time limit run, the enroller engine or a sweep the durable worker runs
 * across organizations, leaves such a record alone until the store cuts
 * over, so nothing is done to it twice and no later run of the move undoes
 * what Siren Cloud did (docs/architecture/enrollers-migration.md, S16-F3).
 * A record mapped from more than one store waits only while none of them
 * has cut over (S16-F8).
 *
 * A WordPress site imports nothing, so it binds
 * {@see \Siren\Core\Services\NoRecordsAwaitingCutover}. Siren Cloud binds
 * {@see \Siren\Migration\Service\Services\StoreRecordsAwaitingCutover}.
 * {@see \Siren\Core\Services\RecordsTheSiteOwns} asks it for a list of models.
 */
interface RecordsAwaitingCutover
{
    /**
     * Of these records of one migration entity in the current organization,
     * the ones a store's move copied while that store has not cut over.
     *
     * @param string $entity The migration entity, such as `membership_hold`, `enroller` or `credit_hold`.
     * @param list<int> $ids Record ids in this organization.
     * @return list<int> The ids that wait for their store's cutover, in the order given.
     * @throws DatastoreErrorException When it can't be read, so a caller acts on none rather than on the site's records.
     */
    public function awaitingCutover(string $entity, array $ids): array;

    /**
     * The same answer as a condition in SQL, for a read that must leave
     * waiting records out of its own statement: true for a row that does
     * not wait. The row's table is aliased `$alias` and keeps the record's
     * id in `id` and its organization in `orgId`. Null when no record can
     * wait on this platform, and the read adds nothing.
     *
     * @param string $entity The migration entity, such as `membership_hold`.
     * @param string $alias The alias the read gives the record's table.
     */
    public function notAwaitingCondition(string $entity, string $alias): ?string;
}
