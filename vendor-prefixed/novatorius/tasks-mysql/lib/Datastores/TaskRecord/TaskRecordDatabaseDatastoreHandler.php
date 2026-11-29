<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Tasks\MySql\Datastores\TaskRecord;

use Siren\Vendor\PHPNomad\Database\Abstracts\IdentifiableDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Exceptions\CoordinatedOperationConflictException;
use Siren\Vendor\PHPNomad\Database\Exceptions\CoordinatedOperationOutcomeUnknownException;
use Siren\Vendor\PHPNomad\Database\Exceptions\CoordinatedOperationReportingFailedException;
use Siren\Vendor\PHPNomad\Database\Interfaces\AtomicOperationStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\CoordinatedQueryStrategy;
use Siren\Vendor\PHPNomad\Database\Interfaces\DatabaseHandler;
use Siren\Vendor\PHPNomad\Database\Services\CloningOperationDatabaseProviderFactory;
use Siren\Vendor\PHPNomad\Database\Services\OperationDatabaseHandlerBridge;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\MySql\Integration\Interfaces\ProvidesOperationBuilders;
use Siren\Vendor\PHPNomad\MySql\Integration\Interfaces\DatabaseStrategy;
use Siren\Vendor\PHPNomad\MySql\Integration\Services\MySqlOperationDatabaseProviderFactory;
use Siren\Vendor\Novatorius\Tasks\MySql\Datastores\TaskRecord\Interfaces\TaskRecordDatastoreHandler;
use Siren\Vendor\Novatorius\Tasks\MySql\Models\Adapters\TaskRecordAdapter;
use Siren\Vendor\Novatorius\Tasks\MySql\Models\TaskRecord;
use Throwable;

class TaskRecordDatabaseDatastoreHandler extends IdentifiableDatabaseDatastoreHandler implements TaskRecordDatastoreHandler, DatabaseHandler
{
    protected DatabaseStrategy $databaseStrategy;
    protected AtomicOperationStrategy $atomicOperationStrategy;

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        TasksTable              $table,
        TaskRecordAdapter       $adapter,
        TableSchemaService      $tableSchemaService,
        DatabaseStrategy        $databaseStrategy,
        AtomicOperationStrategy $atomicOperationStrategy
    ) {
        $this->serviceProvider = $serviceProvider;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = TaskRecord::class;
        $this->databaseStrategy = $databaseStrategy;
        $this->atomicOperationStrategy = $atomicOperationStrategy;
    }

    /** @inheritDoc */
    public function claimNextPending(string $lane): ?TaskRecord
    {
        $coordinator = $this->coordinator();
        if ($coordinator !== null) {
            return $this->claimNextPendingCoordinated($lane, $coordinator);
        }

        $tableName = $this->table->getName();

        try {
            return $this->atomicOperationStrategy->atomic(function () use ($tableName, $lane) {
            // Claim order: priority first, then shortest predicted job (SJF
            // backfill — a small quick task squeezes ahead of a long one so
            // slots turn over faster), then FIFO. Uncosted work (NULL
            // estimatedSeconds) sorts LAST — unknown cost is treated as
            // unknown-EXPENSIVE. The original design let NULL keep its FIFO
            // position (MySQL sorts NULL first in ASC), which silently
            // inverted whenever uncosted work dominated a lane: thousands of
            // legacy NULL rows were claimed ahead of every correctly-costed
            // task, defeating SJF entirely (measured 2026-07-13: 4,295
            // uncosted rows burying 18s tasks for ~28h). Work that must run
            // ahead of the costed queue expresses that through PRIORITY, not
            // through the accident of being uncosted.
            // `attempts < maxAttempts` is the retry cap, and it belongs HERE
            // rather than only in the runner: the claim is the one statement
            // that increments `attempts`, so a claim that skips the check is a
            // claim that inflates the counter past the budget. Without it the
            // reaper's processing → pending flip made an unbounded loop —
            // claim (attempts+1) → worker dies → reap → claim … — which is how
            // 63 production rows ended up with attempts > maxAttempts (max 19)
            // and how task 196585 stayed runnable for three hours at 13/6.
            $rows = $this->databaseStrategy->query(
                $this->databaseStrategy->parse(
                    "SELECT id FROM ?n WHERE status = ?s AND lane = ?s AND attempts < maxAttempts AND (availableAt IS NULL OR availableAt <= NOW()) ORDER BY priority DESC, (estimatedSeconds IS NULL) ASC, estimatedSeconds ASC, id ASC LIMIT 1 FOR UPDATE SKIP LOCKED",
                    $tableName,
                    'pending',
                    $lane
                )
            );

            if (empty($rows)) {
                return null;
            }

            $id = (int) $rows[0]['id'];

            $this->databaseStrategy->query(
                $this->databaseStrategy->parse(
                    "UPDATE ?n SET status = ?s, claimedAt = NOW(), attempts = attempts + 1 WHERE id = ?i",
                    $tableName,
                    'processing',
                    $id
                )
            );

            try {
                return $this->find($id);
            } catch (RecordNotFoundException $e) {
                return null;
            }
            });
        } catch (Throwable $e) {
            if ($this->isDatabaseContention($e)) {
                $this->logContention('claim', null, $e);
                return null;
            }

            throw $e;
        }
    }

    /** @inheritDoc */
    public function reapStaleClaims(int $timeoutSeconds): array
    {
        $coordinator = $this->coordinator();
        if ($coordinator !== null) {
            return $this->reapStaleClaimsCoordinated($timeoutSeconds, $coordinator);
        }

        $tableName = $this->table->getName();
        $timeout = max(1, $timeoutSeconds);

        // Three statements, ordered, in one transaction. The old single
        // statement flipped every expired claim back to `pending` with no
        // budget check and no reason written — the direct cause of the
        // unbounded retry loop AND of failed rows nobody could diagnose.
        try {
            return $this->atomicOperationStrategy->atomic(function () use ($tableName, $timeout): array {
            // 1. Expired lease, budget spent → permanently failed. Must run
            //    before the requeue below, which matches on `processing`.
            $failed = (int) $this->databaseStrategy->query(
                $this->databaseStrategy->parse(
                    "UPDATE ?n
                        SET status = ?s,
                            claimedAt = NULL,
                            lastError = CONCAT('Lease expired after ', ?i, 's with no result (worker died or hung); retry budget exhausted at attempt ', attempts, '/', maxAttempts)
                      WHERE status = ?s
                        AND claimedAt < DATE_SUB(NOW(), INTERVAL ?i SECOND)
                        AND attempts >= maxAttempts",
                    $tableName,
                    'failed',
                    $timeout,
                    'processing',
                    $timeout
                )
            );

            // 2. Expired lease with budget left → back to the lane, carrying
            //    the reason. The attempt was already burned by the claim, so
            //    the budget genuinely shrinks each round and the loop ends.
            $requeued = (int) $this->databaseStrategy->query(
                $this->databaseStrategy->parse(
                    "UPDATE ?n
                        SET status = ?s,
                            claimedAt = NULL,
                            lastError = CONCAT('Lease expired after ', ?i, 's with no result (worker died or hung); requeued at attempt ', attempts, '/', maxAttempts)
                      WHERE status = ?s
                        AND claimedAt < DATE_SUB(NOW(), INTERVAL ?i SECOND)
                        AND attempts < maxAttempts",
                    $tableName,
                    'pending',
                    $timeout,
                    'processing',
                    $timeout
                )
            );

            // 3. Sweep: a `pending` row already past its cap is unclaimable by
            //    the query above, so without this it would sit in the queue
            //    forever, invisible. NULLIF/COALESCE keeps a real error if the
            //    row already has one — never overwrite evidence.
            $failed += (int) $this->databaseStrategy->query(
                $this->databaseStrategy->parse(
                    "UPDATE ?n
                        SET status = ?s,
                            claimedAt = NULL,
                            lastError = COALESCE(
                                NULLIF(TRIM(lastError), ''),
                                CONCAT('Retry budget exhausted at attempt ', attempts, '/', maxAttempts, ' with no error recorded')
                            )
                      WHERE status = ?s
                        AND attempts >= maxAttempts",
                    $tableName,
                    'failed',
                    'pending'
                )
            );

            return ['requeued' => $requeued, 'failed' => $failed];
            });
        } catch (Throwable $e) {
            if ($this->isDatabaseContention($e)) {
                $this->logContention('reap', null, $e);
                return ['requeued' => 0, 'failed' => 0];
            }

            throw $e;
        }
    }

    /**
     * TaskRunner finishes, fails, and releases rows through this method. With
     * a coordinator bound, serialize each mutation on its task row. The local
     * handler is deliberately used inside the callback so its reads and cache
     * invalidations stay within the operation-owned transaction.
     *
     * @param int|string $id
     * @param array<string, mixed> $attributes
     */
    public function update($id, array $attributes): void
    {
        $coordinator = $this->coordinator();
        if ($coordinator === null) {
            parent::update($id, $attributes);
            return;
        }

        $taskId = (int) $id;
        $this->coordinateTask(
            $coordinator,
            $taskId,
            $this->mutationPhase($attributes),
            function (self $handler) use ($taskId, $attributes): bool {
                $handler->update($taskId, $attributes);
                return true;
            },
            false
        );
    }

    private function claimNextPendingCoordinated(string $lane, CoordinatedQueryStrategy $coordinator): ?TaskRecord
    {
        $tableName = $this->table->getName();

        try {
            // This is intentionally a plain read. The coordinator locks only
            // the selected primary-key row, after which the callback rechecks
            // the claim conditions before changing it.
            $rows = $this->databaseStrategy->query(
                $this->databaseStrategy->parse(
                    "SELECT id FROM ?n WHERE status = ?s AND lane = ?s AND attempts < maxAttempts AND (availableAt IS NULL OR availableAt <= NOW()) ORDER BY priority DESC, (estimatedSeconds IS NULL) ASC, estimatedSeconds ASC, id ASC LIMIT 1",
                    $tableName,
                    'pending',
                    $lane
                )
            );
        } catch (Throwable $e) {
            if ($this->isDatabaseContention($e)) {
                $this->logContention('claim', null, $e);
                return null;
            }

            throw $e;
        }

        if (empty($rows)) {
            return null;
        }

        $id = (int) $rows[0]['id'];
        $now = $this->databaseNow();

        return $this->coordinateTask(
            $coordinator,
            $id,
            'claim',
            function (self $handler) use ($id, $now): ?TaskRecord {
                try {
                    $record = $handler->find($id);
                } catch (RecordNotFoundException) {
                    return null;
                }

                if (!$this->isClaimable($record, $now)) {
                    return null;
                }

                $handler->update($id, [
                    'status' => 'processing',
                    'claimedAt' => $now->format('Y-m-d H:i:s'),
                    'attempts' => $record->getAttempts() + 1,
                ]);

                try {
                    return $handler->find($id);
                } catch (RecordNotFoundException) {
                    return null;
                }
            },
            null
        );
    }

    /** @return array{requeued: int, failed: int} */
    private function reapStaleClaimsCoordinated(int $timeoutSeconds, CoordinatedQueryStrategy $coordinator): array
    {
        $tableName = $this->table->getName();
        $timeout = max(1, $timeoutSeconds);
        $counts = ['requeued' => 0, 'failed' => 0];

        try {
            // The id lists are plain reads. Each row is locked and rechecked
            // independently below, avoiding a range update on
            // statusClaimedAtIndex.
            $staleIds = $this->databaseStrategy->query(
                $this->databaseStrategy->parse(
                    "SELECT id FROM ?n WHERE status = ?s AND claimedAt < DATE_SUB(NOW(), INTERVAL ?i SECOND)",
                    $tableName,
                    'processing',
                    $timeout
                )
            );
            $spentPendingIds = $this->databaseStrategy->query(
                $this->databaseStrategy->parse(
                    "SELECT id FROM ?n WHERE status = ?s AND attempts >= maxAttempts",
                    $tableName,
                    'pending'
                )
            );
        } catch (Throwable $e) {
            if ($this->isDatabaseContention($e)) {
                $this->logContention('reap', null, $e);
                return $counts;
            }

            throw $e;
        }

        $now = $this->databaseNow();

        foreach ($staleIds as $row) {
            $outcome = $this->coordinateTask(
                $coordinator,
                (int) $row['id'],
                'reap',
                function (self $handler) use ($timeout, $row, $now): ?string {
                    try {
                        $record = $handler->find((int) $row['id']);
                    } catch (RecordNotFoundException) {
                        return null;
                    }

                    if (!$this->isStaleProcessing($record, $timeout, $now)) {
                        return null;
                    }

                    if ($record->getAttempts() >= $record->getMaxAttempts()) {
                        $handler->update($record->getId(), [
                            'status' => 'failed',
                            'claimedAt' => null,
                            'lastError' => $this->expiredLeaseError($record, $timeout, true),
                        ]);
                        return 'failed';
                    }

                    $handler->update($record->getId(), [
                        'status' => 'pending',
                        'claimedAt' => null,
                        'lastError' => $this->expiredLeaseError($record, $timeout, false),
                    ]);
                    return 'requeued';
                },
                null
            );

            if ($outcome === 'requeued') {
                $counts['requeued']++;
            } elseif ($outcome === 'failed') {
                $counts['failed']++;
            }
        }

        foreach ($spentPendingIds as $row) {
            $outcome = $this->coordinateTask(
                $coordinator,
                (int) $row['id'],
                'reap',
                function (self $handler) use ($row): ?string {
                    try {
                        $record = $handler->find((int) $row['id']);
                    } catch (RecordNotFoundException) {
                        return null;
                    }

                    if ($record->getStatus() !== 'pending' || $record->getAttempts() < $record->getMaxAttempts()) {
                        return null;
                    }

                    $handler->update($record->getId(), [
                        'status' => 'failed',
                        'claimedAt' => null,
                        'lastError' => $this->pendingBudgetError($record),
                    ]);
                    return 'failed';
                },
                null
            );

            if ($outcome === 'failed') {
                $counts['failed']++;
            }
        }

        return $counts;
    }

    private function coordinator(): ?CoordinatedQueryStrategy
    {
        $strategy = $this->serviceProvider->queryStrategy;

        return $strategy instanceof CoordinatedQueryStrategy ? $strategy : null;
    }

    private function coordinateTask(
        CoordinatedQueryStrategy $coordinator,
        int $taskId,
        string $phase,
        callable $operation,
        mixed $default
    ): mixed {
        try {
            $result = $this->operationBridge($coordinator)->coordinate(
                $coordinator,
                $this->table,
                ['id' => $taskId],
                [$this->table],
                ['task' => $this],
                function (array $handlers) use ($operation) {
                    /** @var self $handler */
                    $handler = $handlers['task'];
                    return $operation($handler);
                }
            );

            return $result->getValue();
        } catch (CoordinatedOperationConflictException $e) {
            $this->logContention($phase, $taskId, $e);
            return $default;
        } catch (CoordinatedOperationOutcomeUnknownException $e) {
            $this->logOutcomeUnknown($phase, $taskId, $e);
            return $default;
        } catch (CoordinatedOperationReportingFailedException $e) {
            $failure = $e->getOperationFailure();
            if ($failure instanceof CoordinatedOperationConflictException) {
                $this->logContention($phase, $taskId, $e);
            } else {
                $this->logOutcomeUnknown($phase, $taskId, $e);
            }
            return $default;
        } catch (Throwable $e) {
            if ($this->isDatabaseContention($e)) {
                $this->logContention($phase, $taskId, $e);
                return $default;
            }

            throw $e;
        }
    }

    protected function operationBridge(CoordinatedQueryStrategy $coordinator): OperationDatabaseHandlerBridge
    {
        if ($coordinator instanceof ProvidesOperationBuilders) {
            return new OperationDatabaseHandlerBridge(new MySqlOperationDatabaseProviderFactory($coordinator));
        }

        return new OperationDatabaseHandlerBridge(new CloningOperationDatabaseProviderFactory());
    }

    /**
     * The database's clock, not PHP's. Candidate selection and the reaper
     * compare against MySQL's NOW(), and claimedAt was always written with
     * NOW(); mixing in PHP's clock would disagree whenever PHP and MySQL sit
     * in different time zones or drift, so a recheck could refuse the very
     * row the candidate query selected.
     */
    private function databaseNow(): \DateTime
    {
        $rows = $this->databaseStrategy->query(
            $this->databaseStrategy->parse('SELECT NOW() AS now')
        );

        return new \DateTime((string) ($rows[0]['now'] ?? 'now'));
    }

    private function isClaimable(TaskRecord $record, \DateTime $now): bool
    {
        if ($record->getStatus() !== 'pending' || $record->getAttempts() >= $record->getMaxAttempts()) {
            return false;
        }

        $availableAt = $record->getAvailableAt();
        return $availableAt === null || $availableAt <= $now;
    }

    private function isStaleProcessing(TaskRecord $record, int $timeout, \DateTime $now): bool
    {
        if ($record->getStatus() !== 'processing' || $record->getClaimedAt() === null) {
            return false;
        }

        return $record->getClaimedAt() < (clone $now)->modify("-{$timeout} seconds");
    }

    private function expiredLeaseError(TaskRecord $record, int $timeout, bool $exhausted): string
    {
        $outcome = $exhausted ? 'retry budget exhausted at' : 'requeued at';

        return "Lease expired after {$timeout}s with no result (worker died or hung); {$outcome} attempt {$record->getAttempts()}/{$record->getMaxAttempts()}";
    }

    private function pendingBudgetError(TaskRecord $record): string
    {
        $existing = $record->getLastError();
        if ($existing !== null && trim($existing) !== '') {
            return $existing;
        }

        return "Retry budget exhausted at attempt {$record->getAttempts()}/{$record->getMaxAttempts()} with no error recorded";
    }

    /** @param array<string, mixed> $attributes */
    private function mutationPhase(array $attributes): string
    {
        return match ($attributes['status'] ?? null) {
            'completed' => 'complete',
            'failed' => 'fail',
            'pending' => 'release',
            default => 'update',
        };
    }

    private function isDatabaseContention(Throwable $e): bool
    {
        for ($failure = $e; $failure !== null; $failure = $failure->getPrevious()) {
            if (in_array((int) $failure->getCode(), [1205, 1213], true)) {
                return true;
            }

            if (preg_match('/\\b(?:1205|1213)\\b|deadlock found|lock wait timeout/i', $failure->getMessage()) === 1) {
                return true;
            }
        }

        return false;
    }

    private function logContention(string $phase, ?int $taskId, Throwable $e): void
    {
        $this->serviceProvider->loggerStrategy->warning(
            'Task queue database contention skipped this operation.',
            ['taskId' => $taskId, 'phase' => $phase, 'exception' => get_class($e)]
        );
    }

    private function logOutcomeUnknown(string $phase, int $taskId, Throwable $e): void
    {
        $this->serviceProvider->loggerStrategy->error(
            'Task queue coordinated operation outcome is unknown.',
            ['taskId' => $taskId, 'phase' => $phase, 'exception' => get_class($e)]
        );
    }

    /** @inheritDoc */
    public function workloadByResourceKey(string $lane, int $limit): array
    {
        $tableName = $this->table->getName();

        // Group the runnable head of the lane (claim order) into a per-resource
        // work histogram. The subquery bounds it to the peeked window so the
        // scheduler plans over what it would claim next, not the whole backlog.
        $rows = $this->databaseStrategy->query(
            $this->databaseStrategy->parse(
                "SELECT resourceKey, COUNT(*) AS itemCount, COALESCE(SUM(estimatedSeconds), 0) AS totalSeconds
                 FROM (
                     SELECT resourceKey, estimatedSeconds
                     FROM ?n
                     WHERE lane = ?s AND status = ?s AND (availableAt IS NULL OR availableAt <= NOW())
                     ORDER BY priority DESC, id ASC
                     LIMIT ?i
                 ) w
                 GROUP BY resourceKey",
                $tableName,
                $lane,
                'pending',
                $limit
            )
        );

        $buckets = [];

        foreach ((array) $rows as $row) {
            $buckets[] = [
                'resourceKey' => (string) ($row['resourceKey'] ?? ''),
                'itemCount' => (int) $row['itemCount'],
                'totalSeconds' => (float) $row['totalSeconds'],
            ];
        }

        return $buckets;
    }

    /** @inheritDoc */
    public function completionAccuracyByResourceKey(int $sinceSeconds): array
    {
        $tableName = $this->table->getName();

        // Predicted (estimatedSeconds) vs actual wall (claim→complete) per
        // resource, over recently-completed tasks — the estimate loop's ground
        // truth. Actual includes gate-queue wait, so it's an upper bound on pure
        // compute; the ratio is the calibration signal.
        $rows = $this->databaseStrategy->query(
            $this->databaseStrategy->parse(
                "SELECT resourceKey,
                        COUNT(*) AS samples,
                        AVG(estimatedSeconds) AS predictedAvg,
                        AVG(TIMESTAMPDIFF(SECOND, claimedAt, completedAt)) AS actualAvg
                 FROM ?n
                 WHERE status = ?s
                   AND completedAt >= DATE_SUB(NOW(), INTERVAL ?i SECOND)
                   AND estimatedSeconds IS NOT NULL
                   AND resourceKey IS NOT NULL
                   AND claimedAt IS NOT NULL
                 GROUP BY resourceKey",
                $tableName,
                'completed',
                $sinceSeconds
            )
        );

        $out = [];

        foreach ((array) $rows as $row) {
            $out[] = [
                'resourceKey' => (string) $row['resourceKey'],
                'samples' => (int) $row['samples'],
                'predictedAvg' => (float) $row['predictedAvg'],
                'actualAvg' => (float) $row['actualAvg'],
            ];
        }

        return $out;
    }

    /** @inheritDoc */
    public function getQueueStats(): array
    {
        $tableName = $this->table->getName();

        $rows = $this->databaseStrategy->query(
            $this->databaseStrategy->parse(
                "SELECT lane, status, COUNT(*) AS total,
                        MAX(CASE WHEN status = 'pending' THEN TIMESTAMPDIFF(SECOND, dateCreated, NOW()) END) AS oldestPendingSeconds
                 FROM ?n
                 WHERE status IN ('pending', 'processing')
                 GROUP BY lane, status",
                $tableName
            )
        );

        $stats = [];
        foreach ((array) $rows as $row) {
            $lane = $row['lane'];
            if (!isset($stats[$lane])) {
                $stats[$lane] = ['pending' => 0, 'processing' => 0, 'oldestPendingSeconds' => null];
            }
            $stats[$lane][$row['status']] = (int) $row['total'];
            if ($row['status'] === 'pending' && $row['oldestPendingSeconds'] !== null) {
                $stats[$lane]['oldestPendingSeconds'] = (int) $row['oldestPendingSeconds'];
            }
        }

        return $stats;
    }

    /** @inheritDoc */
    public function completedCountsSince(int $sinceSeconds): array
    {
        $tableName = $this->table->getName();

        $rows = $this->databaseStrategy->query(
            $this->databaseStrategy->parse(
                "SELECT lane, COUNT(*) AS total
                 FROM ?n
                 WHERE status = 'completed' AND completedAt > DATE_SUB(NOW(), INTERVAL ?i SECOND)
                 GROUP BY lane",
                $tableName,
                max(1, $sinceSeconds)
            )
        );

        $counts = [];
        foreach ((array) $rows as $row) {
            $counts[$row['lane']] = (int) $row['total'];
        }

        return $counts;
    }
}
