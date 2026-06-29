<?php

namespace Siren\Utilities\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Utilities\Service\Datastores\LogEntry\LogEntriesTable;

/**
 * Upgrade routine to install the Utilities domain's `log_entries` table on
 * existing Siren installs that predate the Utilities service.
 *
 * Fresh installs already create the table via
 * {@see \Siren\Utilities\Service\Installer}. Upgrade routines only run on
 * version transitions, so this ensures older installs pick up the table
 * without requiring a reinstall.
 */
class InstallUtilitiesService implements UpgradeRoutine
{
    use CanInstallTables;

    public function __construct(InstanceProvider $container)
    {
        $this->container = $container;
    }

    protected function getTablesToInstall(): array
    {
        return [
            LogEntriesTable::class,
        ];
    }

    public static function getTargetVersion(): string
    {
        return '3.2.0';
    }

    public function up(): void
    {
        $this->createTables();
    }
}
