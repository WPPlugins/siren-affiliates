<?php

namespace Siren\Jobs\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Jobs\Service\Datastores\Job\JobsTable;

/**
 * Schema installer for the Jobs domain. Creates the unified `jobs`
 * table used by every domain that registers a JobExecutor — replaces
 * the old Recipes Installer which owned the defunct
 * `recipe_import_jobs` table.
 */
class Installer implements CanSetContainer, Loadable
{
    use HasSettableContainer;
    use CanInstallTables;

    public function load(): void
    {
        $this->createTables();
    }

    protected function getTablesToInstall(): array
    {
        return [
            JobsTable::class,
        ];
    }
}
