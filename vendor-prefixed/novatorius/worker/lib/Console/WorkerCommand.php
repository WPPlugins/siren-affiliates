<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Worker\Console;

use Siren\Vendor\Novatorius\Tasks\MySql\Services\TaskRunner;
use Siren\Vendor\Novatorius\Worker\Schedule\Scheduler;
use Siren\Vendor\Novatorius\Worker\WorkerOptions;
use Siren\Vendor\Novatorius\Worker\WorkerProcess;
use Siren\Vendor\PHPNomad\Console\Interfaces\Command;
use Siren\Vendor\PHPNomad\Console\Interfaces\Input;
use Siren\Vendor\PHPNomad\Console\Interfaces\OutputStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;

/**
 * The `worker` CLI command: a ready-made, production-grade entrypoint any
 * novatorius/service-kernel service can register instead of hand-rolling its
 * own work loop.
 *
 * Register it via {@see \Novatorius\Worker\Initializer} (or add it to the
 * service's own command list) and run `<service> worker --lane=default`. Every
 * dependency resolves from the container the service already boots, so the
 * command drives the exact same wiring — handlers, datastore, idempotency — a
 * dispatched-from-a-request task would.
 */
final class WorkerCommand implements Command
{
    public function __construct(
        private readonly TaskRunner $runner,
        private readonly LoggerStrategy $logger,
        private readonly OutputStrategy $output,
        private readonly Scheduler $scheduler,
    ) {
    }

    public function getSignature(): string
    {
        return 'worker'
            . ' {--lane=default:The lane to process}'
            . ' {--poll=5:Seconds to sleep when the lane is idle}'
            . ' {--max-cycles=0:Recycle after this many claim cycles (0 = unbounded)}'
            . ' {--max-seconds=0:Recycle after this many seconds of uptime (0 = unbounded)}'
            . ' {--max-memory=0:Recycle once resident memory reaches this many MB (0 = unbounded)}'
            . ' {--once:Process a single cycle and exit}';
    }

    public function getDescription(): string
    {
        return 'Run a supervised worker that drains the durable task queue for a lane, with graceful SIGTERM draining and bounded lifetime.';
    }

    public function handle(Input $input): int
    {
        $lane = (string) $input->getParam('lane', 'default');

        $options = new WorkerOptions(
            pollInterval: (int) $input->getParam('poll', 5),
            maxCycles: (int) $input->getParam('max-cycles', 0),
            maxSeconds: (int) $input->getParam('max-seconds', 0),
            maxMemoryMb: (int) $input->getParam('max-memory', 0),
            once: (bool) $input->getParam('once', false),
        );

        $this->output->info("worker: draining lane '{$lane}'");

        (new WorkerProcess($this->runner, $this->logger, $options, $this->scheduler))->run($lane);

        return 0;
    }
}
