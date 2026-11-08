<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Worker;

use Siren\Vendor\Novatorius\Kernel\Database\Traits\CanInstallTables;
use Siren\Vendor\Novatorius\Worker\Schedule\SchedulesTable;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;

/**
 * Installs the worker's own tables. Today that is just the schedule state the
 * {@see \Novatorius\Worker\Schedule\Scheduler} reads; the durable queue's tables
 * belong to {@see \Novatorius\Tasks\MySql\Installer}, loaded alongside this.
 */
class Installer implements Loadable, CanSetContainer
{
    use HasSettableContainer;
    use CanInstallTables;

    /** @inheritDoc */
    protected function getTablesToInstall(): array
    {
        return [
            SchedulesTable::class,
        ];
    }

    public function load(): void
    {
        $this->createTables();
    }
}
