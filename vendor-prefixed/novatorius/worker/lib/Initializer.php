<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Worker;

use Siren\Vendor\Novatorius\Worker\Console\WorkerCommand;
use Siren\Vendor\Novatorius\Worker\Console\WorkerStatsCommand;
use Siren\Vendor\Novatorius\Worker\Schedule\MySqlScheduleStateStore;
use Siren\Vendor\Novatorius\Worker\Schedule\ScheduleRegistry;
use Siren\Vendor\Novatorius\Worker\Schedule\ScheduleStateStore;
use Siren\Vendor\Novatorius\Worker\Schedule\Scheduler;
use Siren\Vendor\PHPNomad\Console\Interfaces\HasCommands;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;

/**
 * Drop this into a service's initializer list to expose the `worker` command
 * and the schedule primitive it drives.
 *
 * It registers the command plus the scheduler bindings; the queue bindings they
 * depend on come from {@see \Novatorius\Tasks\MySql\Initializer}, and the
 * schedule state table from {@see \Novatorius\Worker\Installer} — both the
 * service is expected to load alongside this. The {@see ScheduleRegistry} binds
 * empty by default; a service contributes its own schedules by rebinding it.
 * Nothing here binds a database or a runner — those are the service's own
 * wiring, shared with its request path on purpose.
 */
class Initializer implements HasClassDefinitions, HasCommands
{
    public function getClassDefinitions(): array
    {
        return [
            WorkerCommand::class => WorkerCommand::class,
            WorkerStatsCommand::class => WorkerStatsCommand::class,
            MySqlScheduleStateStore::class => ScheduleStateStore::class,
            ScheduleRegistry::class => ScheduleRegistry::class,
            Scheduler::class => Scheduler::class,
        ];
    }

    public function getCommands(): array
    {
        return [
            WorkerCommand::class,
            WorkerStatsCommand::class,
        ];
    }
}
