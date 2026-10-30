<?php

namespace Siren\Utilities\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Utilities\Service\Datastores\Moment\MomentsTable;

/**
 * Installs the `moments` table on sites from before it, so a moment such as
 * a payout being sent is announced once on them too.
 *
 * Fresh installs create it through {@see \Siren\Utilities\Service\Installer}.
 */
class InstallMomentsTable implements UpgradeRoutine
{
    use CanInstallTables;

    public function __construct(InstanceProvider $container)
    {
        $this->container = $container;
    }

    protected function getTablesToInstall(): array
    {
        return [
            MomentsTable::class,
        ];
    }

    public static function getTargetVersion(): string
    {
        return '3.6.263';
    }

    public function up(): void
    {
        $this->createTables();
    }
}
