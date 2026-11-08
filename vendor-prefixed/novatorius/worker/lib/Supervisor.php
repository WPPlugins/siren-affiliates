<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Worker;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;

/**
 * Runs one {@see WorkerProcess} per lane as a child process and keeps them
 * alive, so a single container can drain several lanes and a crashed lane comes
 * back on its own.
 *
 * Each lane gets its own forked child. Crucially, the child builds its
 * {@see WorkerContext} from the supplied factory AFTER forking, never before:
 * a database connection shared across a fork is a corruption bug waiting to
 * happen, so every child opens its own. A child that exits while the supervisor
 * is still running is re-forked after a backoff that grows with how fast it
 * keeps crashing (a poison lane shouldn't spin the CPU); a clean exit under
 * shutdown is left alone.
 *
 * SIGTERM is forwarded to every child and then awaited, so a redeploy drains
 * all lanes gracefully. Without ext-pcntl there is no forking — the supervisor
 * runs the first lane inline instead, which still gets graceful draining and
 * lifetime bounds from {@see WorkerProcess}.
 */
final class Supervisor
{
    /** @var array<int, string> pid => lane */
    private array $children = [];
    /** @var array<string, int> lane => consecutive crash count */
    private array $crashes = [];
    private bool $shuttingDown = false;

    /**
     * @param callable(string $lane): WorkerContext $contextFactory Builds a
     *        freshly-booted context for a lane. Invoked once per (re)fork,
     *        inside the child, so each lane owns its resources.
     */
    public function __construct(
        private readonly mixed $contextFactory,
        private readonly LoggerStrategy $logger,
        private readonly WorkerOptions $options = new WorkerOptions(),
        /** Ceiling for the crash backoff, in seconds. */
        private readonly int $maxBackoffSeconds = 30,
    ) {
    }

    /**
     * @param string[] $lanes
     * @return int Process exit code.
     */
    public function run(array $lanes): int
    {
        $lanes = array_values(array_unique(array_filter($lanes))) ?: ['default'];

        if (count($lanes) === 1 || !function_exists('pcntl_fork')) {
            if (count($lanes) > 1) {
                $this->logger->warning('ext-pcntl unavailable — supervising a single lane inline: ' . $lanes[0]);
            }

            return $this->runInline($lanes[0]);
        }

        pcntl_async_signals(true);
        $forward = function (): void {
            $this->shuttingDown = true;
            foreach (array_keys($this->children) as $pid) {
                posix_kill($pid, SIGTERM);
            }
        };
        pcntl_signal(SIGTERM, $forward);
        pcntl_signal(SIGINT, $forward);

        foreach ($lanes as $lane) {
            $this->spawn($lane);
        }

        while ($this->children !== []) {
            $pid = pcntl_wait($status);
            if ($pid <= 0) {
                continue;
            }

            $lane = $this->children[$pid] ?? null;
            unset($this->children[$pid]);
            if ($lane === null) {
                continue;
            }

            if ($this->shuttingDown) {
                $this->logger->info("lane '{$lane}' drained and exited");
                continue;
            }

            $this->crashes[$lane] = ($this->crashes[$lane] ?? 0) + 1;
            $delay = $this->backoffFor($this->crashes[$lane]);
            $this->logger->warning("lane '{$lane}' exited unexpectedly — restarting in {$delay}s");
            if ($delay > 0) {
                sleep($delay);
            }
            $this->spawn($lane);
        }

        return 0;
    }

    /**
     * Backoff before re-forking a crashed lane: none on the first crash, then
     * exponential, capped. Reset to zero by any interval the lane stays up
     * (the caller clears the counter — see {@see spawn()}).
     */
    public function backoffFor(int $consecutiveCrashes): int
    {
        if ($consecutiveCrashes <= 1) {
            return 0;
        }

        return (int) min($this->maxBackoffSeconds, 2 ** ($consecutiveCrashes - 1));
    }

    private function spawn(string $lane): void
    {
        $pid = pcntl_fork();

        if ($pid === -1) {
            $this->logger->error("could not fork lane '{$lane}'");
            return;
        }

        if ($pid === 0) {
            // Child: build fresh resources for this lane, then run it.
            $context = ($this->contextFactory)($lane);
            $worker = new WorkerProcess($context->runner, $context->logger, $this->options);
            $worker->run($lane);
            exit(0);
        }

        $this->children[$pid] = $lane;
    }

    private function runInline(string $lane): int
    {
        $context = ($this->contextFactory)($lane);
        (new WorkerProcess($context->runner, $context->logger, $this->options))->run($lane);

        return 0;
    }
}
