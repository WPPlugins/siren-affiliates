<?php

namespace Siren\Jobs\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Database\Interfaces\TableUpdateStrategy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Jobs\Core\Interfaces\JobClock;
use Siren\Jobs\Core\Interfaces\RunningJobClaimBackfill;
use Siren\Jobs\Service\Datastores\Job\JobsTable;
use Siren\Jobs\Service\Services\JobService;

/**
 * Adds the claim columns (`claimedUntil`, `claimMark`) to a `jobs` table from
 * before them, and gives every job that is running now a claim that ends one
 * lease from now.
 *
 * A job that was running when the upgrade ran may have lost its worker, and
 * with no claim end nothing could ever take it over. With one, the next task
 * that reaches it after the lease takes it over, and a job whose worker is
 * alive renews the claim with its progress writes.
 *
 * Safe to run more than once, since only a running job with no claim gets one.
 * WordPress runs it through its versioned upgrades. The SaaS has no version
 * gate and runs it on every boot, after its column sync.
 */
class AddJobClaimColumns implements UpgradeRoutine
{
    public function __construct(
        // The column sync works on the table definition itself.
        /** @phpstan-ignore phpnomad.database.concreteTableHint */
        protected JobsTable $table,
        protected TableUpdateStrategy $strategy,
        protected RunningJobClaimBackfill $backfill,
        protected JobClock $clock
    ) {
    }

    public static function getTargetVersion(): string
    {
        return '3.6.271';
    }

    public function up(): void
    {
        try {
            $this->strategy->syncColumns($this->table);
        } catch (DatastoreErrorException $e) {
            // The table may not exist yet (fresh install). CREATE TABLE will
            // pick up the columns from the definition, and no job is running.
            return;
        }

        $until = \DateTimeImmutable::createFromInterface($this->clock->now())
            ->setTimezone(new \DateTimeZone('UTC'))
            ->modify('+' . JobService::CLAIM_LEASE_SECONDS . ' seconds');

        $this->backfill->giveRunningJobsAClaim($this->table->getName(), $until->format('Y-m-d H:i:s'));
    }
}
