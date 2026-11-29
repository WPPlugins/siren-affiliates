<?php
/**
 * @license GPL-2.0-or-later
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\Novatorius\Tasks\MySql;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Vendor\Novatorius\Kernel\Database\Traits\CanInstallTables;
use Siren\Vendor\Novatorius\Tasks\MySql\Datastores\TaskRecord\TasksTable;
use Siren\Vendor\Novatorius\Tasks\MySql\Idempotency\TaskIdempotencyTable;

class Installer implements Loadable, CanSetContainer
{
    use HasSettableContainer;
    use CanInstallTables;

    /** @inheritDoc */
    protected function getTablesToInstall(): array
    {
        return [
            TasksTable::class,
            TaskIdempotencyTable::class,
        ];
    }

    public function load(): void
    {
        $this->createTables();
    }
}
