<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Worker\Schedule;

/**
 * Durable, concurrency-safe "is this schedule due, and if so claim it" state.
 *
 * One row per schedule key tracks when the schedule next runs. The claim is the
 * whole point of the durability: many workers (the fork supervisor runs several)
 * call this every tick, and exactly one must win each occurrence. Winning both
 * advances the next-run marker and reports the win, in a single atomic step, so
 * a loser sees the already-advanced marker and stands down.
 */
interface ScheduleStateStore
{
    /**
     * Atomically claims the schedule's current occurrence if it is due.
     *
     * On the first-ever call for a key the state row is created due-now, so a
     * freshly deployed schedule fires on the next tick rather than waiting a
     * full interval. Returns true exactly once per occurrence (advancing the
     * next run to now + interval); returns false when not yet due or when
     * another worker already claimed this occurrence.
     */
    public function claimDue(string $key, int $intervalSeconds): bool;
}
