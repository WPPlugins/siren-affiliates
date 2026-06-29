<?php

namespace Siren\Jobs\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Jobs\Service\Datastores\Job\JobsTable;

/**
 * Installs the unified `jobs` table. Fresh installs already create it
 * via {@see \Siren\Core\Installer}; this routine exists so existing
 * Siren installations upgrading past 3.2.0 pick up the table without a
 * manual reinstall.
 *
 * Replaces the per-domain `recipe_import_jobs` table installer —
 * recipe imports and debug repairs now share this one table via the
 * {@see \Siren\Jobs\Core\Interfaces\JobExecutor} abstraction.
 */
class InstallJobsService implements UpgradeRoutine
{
    use CanInstallTables;

    public function __construct(InstanceProvider $container)
    {
        $this->container = $container;
    }

    protected function getTablesToInstall(): array
    {
        return [
            JobsTable::class,
        ];
    }

    public static function getTargetVersion(): string
    {
        return '3.3.0';
    }

    public function up(): void
    {
        $this->createTables();
    }
}
