<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Worker\Schedule;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\TaskStrategy;
use Throwable;

/**
 * Drives the registered schedules off the worker loop — the SaaS stand-in for
 * Action Scheduler's cron.
 *
 * The worker calls {@see tick()} every cycle. That cadence is deliberately far
 * finer than any real schedule (sub-second when the queue is busy), so tick()
 * self-throttles: it does nothing until at least $minTickIntervalSeconds have
 * passed since its last real pass, which keeps it from hammering the state
 * store on every spin while still checking often enough that a 60-second
 * schedule is never meaningfully late. A due schedule's task is dispatched onto
 * the same durable queue everything else runs on; the per-schedule claim makes
 * the dispatch happen once even across the fork supervisor's several workers.
 */
final class Scheduler
{
    private int $lastTickAt = 0;

    public function __construct(
        private readonly ScheduleRegistry $registry,
        private readonly ScheduleStateStore $store,
        private readonly TaskStrategy $tasks,
        private readonly LoggerStrategy $logger,
        private readonly int $minTickIntervalSeconds = 30,
    ) {
    }

    /**
     * Dispatches the tasks for every schedule that has come due. Returns the
     * number dispatched this tick (0 when throttled, empty, or nothing due).
     */
    public function tick(): int
    {
        $schedules = $this->registry->all();
        if ($schedules === []) {
            return 0;
        }

        $now = time();
        if ($now - $this->lastTickAt < $this->minTickIntervalSeconds) {
            return 0;
        }
        $this->lastTickAt = $now;

        $dispatched = 0;

        foreach ($schedules as $schedule) {
            try {
                if (!$this->store->claimDue($schedule->getKey(), $schedule->getIntervalSeconds())) {
                    continue;
                }

                $this->tasks->dispatch($schedule->createTask());
                $this->logger->info("scheduler dispatched '{$schedule->getKey()}'");
                $dispatched++;
            } catch (Throwable $e) {
                // One misbehaving schedule must not stop the others this tick.
                $this->logger->warning("scheduler skipped '{$schedule->getKey()}': {$e->getMessage()}");
            }
        }

        return $dispatched;
    }
}
