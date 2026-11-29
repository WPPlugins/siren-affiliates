<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Worker\Schedule;

/**
 * The set of schedules the worker drives.
 *
 * A service populates this (typically by rebinding it with its own schedules in
 * its container) and the {@see Scheduler} reads it each tick. The default is
 * empty, so a worker with no schedules configured simply never fires the
 * scheduler — the queue-only behaviour is unchanged.
 *
 * Keyed by {@see Schedule::getKey()}: registering a second schedule under a key
 * already present replaces the first, so a service can override a default
 * schedule without ending up with two.
 */
final class ScheduleRegistry
{
    /** @var array<string, Schedule> */
    private array $schedules = [];

    /**
     * @param iterable<Schedule> $schedules
     */
    public function __construct(iterable $schedules = [])
    {
        foreach ($schedules as $schedule) {
            $this->register($schedule);
        }
    }

    public function register(Schedule $schedule): void
    {
        $this->schedules[$schedule->getKey()] = $schedule;
    }

    /**
     * @return list<Schedule>
     */
    public function all(): array
    {
        return array_values($this->schedules);
    }
}
