<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Worker;

use Siren\Vendor\Novatorius\Tasks\MySql\Services\TaskRunner;
use Siren\Vendor\Novatorius\Worker\Schedule\Scheduler;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;

/**
 * The production loop around a {@see TaskRunner}: everything a durable worker
 * needs that the bare `while (true)` runner deliberately leaves out.
 *
 * The runner already knows how to claim one task, run it, and retry it. What it
 * does not know is when to stop. This wraps its single-cycle {@see TaskRunner::tick()}
 * with the two things a real deployment needs:
 *
 *  - Graceful draining. A SIGTERM (the signal every orchestrator sends before
 *    it kills a container) sets a stop flag rather than aborting mid-task. The
 *    flag is only read at the top of the loop, so a task already in flight
 *    always finishes and is marked complete — a redeploy never abandons claimed
 *    work to wait out its lease.
 *  - Bounded lifetime. Reaching any of the {@see WorkerOptions} bounds (cycles,
 *    uptime, resident memory) exits the loop cleanly for the supervisor to
 *    restart, which is how a leak-prone PHP process stays healthy indefinitely.
 *
 * Signal handling needs ext-pcntl; without it the loop still runs and still
 * honours the lifetime bounds, it just can't drain early on a signal.
 *
 * When given a {@see Scheduler}, the loop also drives it each cycle — the
 * SaaS's Action Scheduler replacement. The scheduler self-throttles, so
 * ticking it on every spin is cheap; a due schedule dispatches its task onto
 * the same queue this worker then drains.
 */
final class WorkerProcess
{
    private bool $stopRequested = false;
    private ?string $stopReason = null;

    public function __construct(
        private readonly TaskRunner $runner,
        private readonly LoggerStrategy $logger,
        private readonly WorkerOptions $options = new WorkerOptions(),
        private readonly ?Scheduler $scheduler = null,
    ) {
    }

    /**
     * Ask the loop to finish its current task and exit. Idempotent: the first
     * reason wins, so a later bound can't relabel a signal-driven shutdown.
     */
    public function requestStop(string $reason = 'requested'): void
    {
        if (!$this->stopRequested) {
            $this->stopRequested = true;
            $this->stopReason = $reason;
        }
    }

    public function stopReason(): ?string
    {
        return $this->stopReason;
    }

    /**
     * Claim and process tasks on $lane until a stop is requested or a lifetime
     * bound is hit. Blocks; returns on a clean, drained shutdown.
     */
    public function run(string $lane): void
    {
        $this->installSignalHandlers();
        $this->logger->info("worker started (lane: {$lane})");

        $startedAt = time();
        $cycles = 0;

        while (true) {
            if ($this->stopRequested) {
                break;
            }

            $limit = $this->lifetimeLimitReached($cycles, $startedAt);
            if ($limit !== null) {
                $this->requestStop($limit);
                break;
            }

            // Fire any due schedules before draining. Self-throttled, so this
            // is a no-op on most spins; it dispatches onto the same queue the
            // tick below then drains.
            $this->scheduler?->tick();

            // A signal delivered during tick() only sets the flag (async
            // dispatch); the task in flight still runs to completion here.
            $processed = $this->runner->tick($lane);
            $cycles++;

            if ($this->options->once) {
                $this->requestStop('once');
                break;
            }

            if (!$processed) {
                $this->pause($this->options->pollInterval);
            }
        }

        $this->logger->info("worker stopped (lane: {$lane}, reason: {$this->stopReason}, cycles: {$cycles})");
    }

    /**
     * @return string|null The bound that was hit, or null if none.
     */
    private function lifetimeLimitReached(int $cycles, int $startedAt): ?string
    {
        if ($this->options->maxCycles > 0 && $cycles >= $this->options->maxCycles) {
            return 'max-cycles';
        }

        if ($this->options->maxSeconds > 0 && (time() - $startedAt) >= $this->options->maxSeconds) {
            return 'max-seconds';
        }

        if ($this->options->maxMemoryMb > 0 && memory_get_usage(true) >= $this->options->maxMemoryMb * 1048576) {
            return 'max-memory';
        }

        return null;
    }

    /**
     * Idle backoff. With async signals enabled a SIGTERM interrupts the sleep,
     * so a shutdown never waits out a full poll interval.
     */
    private function pause(int $seconds): void
    {
        if ($seconds > 0) {
            sleep($seconds);
        }
    }

    private function installSignalHandlers(): void
    {
        if (!function_exists('pcntl_async_signals')) {
            $this->logger->warning('ext-pcntl unavailable — worker will recycle on lifetime bounds only, not on SIGTERM.');
            return;
        }

        pcntl_async_signals(true);

        $handler = function (int $signo): void {
            $this->requestStop($signo === SIGINT ? 'SIGINT' : 'SIGTERM');
        };

        pcntl_signal(SIGTERM, $handler);
        pcntl_signal(SIGINT, $handler);
    }
}
