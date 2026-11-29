<?php

namespace Siren\Jobs\Core\Interfaces;

/**
 * Gives the jobs that are running a claim that ends at a time, for the upgrade
 * that adds claims. It works across every org in one statement, since an
 * upgrade runs with no org in hand.
 *
 * @see \Siren\Jobs\Service\UpgradeRoutines\AddJobClaimColumns
 */
interface RunningJobClaimBackfill
{
    /**
     * Sets `claimedUntil` on every running job that has none. A job with one is
     * left alone, so a second run changes nothing.
     *
     * @param string $tableName Fully-prefixed jobs table name.
     * @param string $claimedUntil The claim end, in UTC as the table stores a time.
     */
    public function giveRunningJobsAClaim(string $tableName, string $claimedUntil): void;
}
