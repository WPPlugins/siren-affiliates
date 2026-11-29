<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Worker\Schedule;

use Siren\Vendor\PHPNomad\Database\Interfaces\AtomicOperationStrategy;
use Siren\Vendor\PHPNomad\MySql\Integration\Interfaces\DatabaseStrategy;

/**
 * MySQL-backed schedule state.
 *
 * The claim is a two-step, lock-guarded advance so the fork supervisor's
 * several workers never double-fire an occurrence:
 *
 *  1. INSERT IGNORE ensures the key's row exists, created due-now (NOW()) so a
 *     brand-new schedule fires on the next tick, not a full interval later. The
 *     UNIQUE key on scheduleKey makes the IGNORE a no-op once the row exists.
 *  2. Inside one atomic block, SELECT ... FOR UPDATE takes a row lock on the
 *     key and only when nextRunAt has arrived. The winner advances nextRunAt to
 *     now + interval and returns true; every other worker either finds no due
 *     row (the marker already moved) or blocks on the lock and then sees the
 *     advanced marker — so it returns false. The next run is anchored to
 *     dispatch time (NOW()), which cannot burst-fire after downtime the way
 *     replaying a fixed cron would.
 */
final class MySqlScheduleStateStore implements ScheduleStateStore
{
    public function __construct(
        private readonly SchedulesTable $table,
        private readonly DatabaseStrategy $database,
        private readonly AtomicOperationStrategy $atomic,
    ) {
    }

    public function claimDue(string $key, int $intervalSeconds): bool
    {
        $tableName = $this->table->getName();

        $this->database->query(
            $this->database->parse(
                'INSERT IGNORE INTO ?n (scheduleKey, nextRunAt) VALUES (?s, NOW())',
                $tableName,
                $key,
            )
        );

        return (bool) $this->atomic->atomic(function () use ($tableName, $key, $intervalSeconds): bool {
            $due = $this->database->query(
                $this->database->parse(
                    'SELECT id FROM ?n WHERE scheduleKey = ?s AND nextRunAt <= NOW() LIMIT 1 FOR UPDATE',
                    $tableName,
                    $key,
                )
            );

            if (empty($due)) {
                return false;
            }

            $this->database->query(
                $this->database->parse(
                    'UPDATE ?n SET nextRunAt = DATE_ADD(NOW(), INTERVAL ?i SECOND), lastRunAt = NOW() WHERE scheduleKey = ?s',
                    $tableName,
                    $intervalSeconds,
                    $key,
                )
            );

            return true;
        });
    }
}
