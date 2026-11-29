<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Tasks\MySql\Datastores\TaskRecord\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\Novatorius\Tasks\MySql\Models\TaskRecord;

interface TaskRecordDatastore extends Datastore, DatastoreHasPrimaryKey
{
    /**
     * Atomically claim the next runnable task in a lane (pending, available,
     * still inside its retry budget, highest priority first, then oldest).
     */
    public function claimNextPending(string $lane): ?TaskRecord;

    /**
     * Close out tasks whose claim outlived the lease (worker died mid-task),
     * enforcing the retry cap on the way out: an expired claim with budget
     * left goes back to the lane, one without goes to `failed`. Also sweeps
     * up any `pending` row that is already past its cap — such a row can
     * never legitimately run again, so leaving it queued is a leak.
     *
     * Every row this touches gets an explicit `lastError`: the reaper has no
     * throwable in hand, so it writes the reason itself rather than leaving a
     * blank (see the failure-and-logging doctrine).
     *
     * @return array{requeued: int, failed: int}
     */
    public function reapStaleClaims(int $timeoutSeconds): array;

    /**
     * The per-resource work histogram over a lane's runnable head — for each
     * resourceKey among the next `$limit` claimable tasks, the count and the
     * summed predicted wall-seconds. The scheduler's look-ahead input.
     *
     * @return array<int, array{resourceKey: string, itemCount: int, totalSeconds: float}>
     */
    public function workloadByResourceKey(string $lane, int $limit): array;

    /**
     * Predicted (estimatedSeconds) vs actual wall-time (claim→complete) per
     * resource, averaged over tasks completed in the last `$sinceSeconds` — the
     * estimate loop's ground truth. Actual includes gate-queue wait.
     *
     * @return array<int, array{resourceKey: string, samples: int, predictedAvg: float, actualAvg: float}>
     */
    public function completionAccuracyByResourceKey(int $sinceSeconds): array;

    /**
     * Pending/processing counts and oldest-pending age per lane, for
     * queue-depth monitoring.
     *
     * @return array<string, array{pending: int, processing: int, oldestPendingSeconds: int|null}>
     */
    public function getQueueStats(): array;

    /**
     * Completed-task counts per lane over the last `$sinceSeconds` — the
     * measured drain rate a scheduler compares against queue depth to decide
     * whether a lane is hungry or saturated.
     *
     * @return array<string, int> lane => completed count
     */
    public function completedCountsSince(int $sinceSeconds): array;
}
