<?php

namespace Siren\Jobs\Core\Datastores\Job\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * @see \Siren\Jobs\Service\Datastores\Job\JobDatabaseDatastoreHandler
 */
interface JobDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * How many of the current tenant's jobs of a type have the given status,
     * for each of the subtypes, in one read. A subtype with none is left out.
     *
     * @param list<string> $subtypes
     * @return array<string, int> The count by subtype.
     */
    public function countByStatusAndSubtype(string $type, string $status, array $subtypes): array;

    /**
     * Claims a job for one run in one conditional update: it matches the row
     * only while the row still has the status the caller read and, for a
     * running job, the lease the caller read, and it then sets `running`,
     * the mark and the new lease end. Where the update matched nothing the
     * row is left as it was, so of several callers only the one whose mark
     * the row holds afterwards has claimed it. The update reports no row
     * count, which is why the mark is read back.
     *
     * @param string $fromStatus The status the caller read: queued, or running for a job whose lease passed.
     * @param string|null $heldUntil The lease end the caller read, for a running job. Null for a queued one.
     * @param string $claimedUntil The new lease end, in UTC as the table stores a time.
     * @param int|null $attempts The tries the job has now, written with the claim when it counts the run it replaces as one.
     */
    public function claim(int $id, string $fromStatus, ?string $heldUntil, string $mark, string $claimedUntil, ?int $attempts = null): void;

    /**
     * Changes a job only while its row still carries the given claim mark. Where
     * the mark has moved on, because another worker took the job over, the update
     * matches nothing and the row is left as it was. The update reports no row
     * count, so the caller reads the row back to see whose mark it holds.
     *
     * @param array<string, mixed> $changes
     */
    public function updateClaimed(int $id, string $mark, array $changes): void;
}
