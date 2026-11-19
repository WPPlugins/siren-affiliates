<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Tasks\MySql\Datastores\TaskRecord\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\Novatorius\Tasks\MySql\Models\TaskRecord;

interface TaskRecordDatastoreHandler extends Datastore, DatastoreHasPrimaryKey
{
    public function claimNextPending(string $lane): ?TaskRecord;

    /**
     * @return array{requeued: int, failed: int}
     */
    public function reapStaleClaims(int $timeoutSeconds): array;

    /**
     * Per-resource work histogram over the runnable head of a lane.
     *
     * @return array<int, array{resourceKey: string, itemCount: int, totalSeconds: float}>
     */
    public function workloadByResourceKey(string $lane, int $limit): array;

    /**
     * Predicted-vs-actual accuracy per resource over recently-completed tasks.
     *
     * @return array<int, array{resourceKey: string, samples: int, predictedAvg: float, actualAvg: float}>
     */
    public function completionAccuracyByResourceKey(int $sinceSeconds): array;

    /**
     * @return array<string, array{pending: int, processing: int, oldestPendingSeconds: int|null}>
     */
    public function getQueueStats(): array;

    /**
     * Completed counts per lane over the last `$sinceSeconds` (drain rate).
     *
     * @return array<string, int> lane => completed count
     */
    public function completedCountsSince(int $sinceSeconds): array;
}
