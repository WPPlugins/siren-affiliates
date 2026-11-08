<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Tasks\MySql\Idempotency;

use Siren\Vendor\PHPNomad\Database\Interfaces\AtomicOperationStrategy;
use Siren\Vendor\PHPNomad\MySql\Integration\Interfaces\DatabaseStrategy;
use Siren\Vendor\PHPNomad\Tasks\Exceptions\TaskException;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\IdempotencyStore;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\IsIdempotent;

/**
 * MySQL implementation of the phpnomad/tasks IdempotencyStore: one row per
 * idempotency key (SHA-256 hashed), with a short-lived run lock
 * (lockedUntil) and a replay-suppression window (doneUntil).
 */
class MySqlIdempotencyStore implements IdempotencyStore
{
    public function __construct(
        protected TaskIdempotencyTable    $table,
        protected DatabaseStrategy        $databaseStrategy,
        protected AtomicOperationStrategy $atomicOperationStrategy
    ) {}

    /** @inheritDoc */
    public function acquire(IsIdempotent $task, int $lockTtlSeconds): bool
    {
        $keyHash = $this->hash($task);
        $tableName = $this->table->getName();

        try {
            return (bool) $this->atomicOperationStrategy->atomic(function () use ($tableName, $keyHash, $lockTtlSeconds) {
                $rows = $this->databaseStrategy->query(
                    $this->databaseStrategy->parse(
                        "SELECT id, lockedUntil, doneUntil FROM ?n WHERE keyHash = ?s FOR UPDATE",
                        $tableName,
                        $keyHash
                    )
                );

                if (!empty($rows)) {
                    $row = $rows[0];
                    $now = new \DateTime();

                    if (!empty($row['doneUntil']) && new \DateTime($row['doneUntil']) > $now) {
                        return false;
                    }

                    if (!empty($row['lockedUntil']) && new \DateTime($row['lockedUntil']) > $now) {
                        return false;
                    }

                    $this->databaseStrategy->query(
                        $this->databaseStrategy->parse(
                            "UPDATE ?n SET lockedUntil = DATE_ADD(NOW(), INTERVAL ?i SECOND) WHERE id = ?i",
                            $tableName,
                            $lockTtlSeconds,
                            (int) $row['id']
                        )
                    );

                    return true;
                }

                $this->databaseStrategy->query(
                    $this->databaseStrategy->parse(
                        "INSERT INTO ?n (keyHash, lockedUntil, dateCreated) VALUES (?s, DATE_ADD(NOW(), INTERVAL ?i SECOND), NOW())
                         ON DUPLICATE KEY UPDATE id = id",
                        $tableName,
                        $keyHash,
                        $lockTtlSeconds
                    )
                );

                return true;
            });
        } catch (\Throwable $e) {
            throw new TaskException(\esc_html('Idempotency acquire failed: ' . $e->getMessage()), 0, $e);
        }
    }

    /** @inheritDoc */
    public function markDone(IsIdempotent $task, int $doneTtlSeconds): void
    {
        try {
            $this->databaseStrategy->query(
                $this->databaseStrategy->parse(
                    "INSERT INTO ?n (keyHash, doneUntil, dateCreated) VALUES (?s, DATE_ADD(NOW(), INTERVAL ?i SECOND), NOW())
                     ON DUPLICATE KEY UPDATE doneUntil = DATE_ADD(NOW(), INTERVAL ?i SECOND), lockedUntil = NULL",
                    $this->table->getName(),
                    $this->hash($task),
                    $doneTtlSeconds,
                    $doneTtlSeconds
                )
            );
        } catch (\Throwable $e) {
            throw new TaskException(\esc_html('Idempotency markDone failed: ' . $e->getMessage()), 0, $e);
        }
    }

    /** @inheritDoc */
    public function isDone(IsIdempotent $task): bool
    {
        try {
            $rows = $this->databaseStrategy->query(
                $this->databaseStrategy->parse(
                    "SELECT id FROM ?n WHERE keyHash = ?s AND doneUntil IS NOT NULL AND doneUntil > NOW()",
                    $this->table->getName(),
                    $this->hash($task)
                )
            );

            return !empty($rows);
        } catch (\Throwable $e) {
            throw new TaskException(\esc_html('Idempotency isDone failed: ' . $e->getMessage()), 0, $e);
        }
    }

    /** @inheritDoc */
    public function release(IsIdempotent $task): void
    {
        try {
            $this->databaseStrategy->query(
                $this->databaseStrategy->parse(
                    "UPDATE ?n SET lockedUntil = NULL WHERE keyHash = ?s",
                    $this->table->getName(),
                    $this->hash($task)
                )
            );
        } catch (\Throwable $e) {
            throw new TaskException(\esc_html('Idempotency release failed: ' . $e->getMessage()), 0, $e);
        }
    }

    /**
     * Prune rows whose done/lock windows have both lapsed. Call periodically
     * (e.g. from a scheduled maintenance task) to keep the table bounded.
     */
    public function purgeExpired(): int
    {
        return (int) $this->databaseStrategy->query(
            $this->databaseStrategy->parse(
                "DELETE FROM ?n WHERE (doneUntil IS NULL OR doneUntil < NOW()) AND (lockedUntil IS NULL OR lockedUntil < NOW())",
                $this->table->getName()
            )
        );
    }

    protected function hash(IsIdempotent $task): string
    {
        return hash('sha256', $task->idempotencyKey());
    }
}
