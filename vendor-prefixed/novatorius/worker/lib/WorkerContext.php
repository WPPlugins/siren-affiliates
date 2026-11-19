<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Worker;

use Siren\Vendor\Novatorius\Tasks\MySql\Services\TaskRunner;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;

/**
 * The two things the standalone {@see bin/worker} entrypoint needs from a
 * consuming service: a booted {@see TaskRunner} (its container already wired
 * with the queue bindings and the service's task handlers) and a logger.
 *
 * A service's bootstrap file returns one of these. Keeping it to the runner and
 * the logger is deliberate — the entrypoint stays ignorant of how the service
 * boots its container, so any novatorius/service-kernel app can drop in.
 */
final class WorkerContext
{
    public function __construct(
        public readonly TaskRunner $runner,
        public readonly LoggerStrategy $logger,
    ) {
    }
}
