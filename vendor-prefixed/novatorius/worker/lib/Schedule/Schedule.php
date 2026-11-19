<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Worker\Schedule;

use Siren\Vendor\PHPNomad\Tasks\Interfaces\Task;

/**
 * A recurring piece of work the worker fires on a cadence.
 *
 * This is the SaaS replacement for WordPress Action Scheduler's
 * `as_schedule_cron_action`: a service declares a Schedule (a key, an interval,
 * and the task to run), and the worker's {@see Scheduler} dispatches that task
 * roughly every interval — durably, so a restart never loses the cadence, and
 * idempotently, so overlapping workers never double-fire an occurrence.
 *
 * The dispatched task SHOULD itself be idempotent
 * ({@see \PHPNomad\Tasks\Interfaces\IsIdempotent}). The scheduler guarantees a
 * given occurrence is claimed once; task-level idempotency covers the rest (a
 * redelivered or retried task).
 */
interface Schedule
{
    /**
     * A stable, unique identifier for this schedule. It keys the durable state
     * row, so it must not change between deploys or the cadence resets.
     */
    public function getKey(): string;

    /**
     * How often, in seconds, the task should fire. The scheduler anchors the
     * next run to dispatch time, so this is a minimum spacing, not a wall-clock
     * cron — a daily sweep uses 86400, an hourly reconcile 3600.
     */
    public function getIntervalSeconds(): int;

    /**
     * Builds the task to dispatch when the schedule comes due. Called once per
     * occurrence, so a fresh instance is fine.
     */
    public function createTask(): Task;
}
