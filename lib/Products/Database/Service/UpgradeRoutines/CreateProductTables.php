<?php

namespace Siren\Products\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Products\Database\Service\Installer;

/**
 * Creates the product tables on WordPress installs that predate them.
 *
 * New installs get them from {@see Installer}. This reuses the framework's
 * table creation, as {@see \Siren\Credits\Database\Service\UpgradeRoutines\CreateCreditHoldTables}
 * does, which issues `CREATE TABLE IF NOT EXISTS`, so running it again
 * changes nothing. Nothing reads or writes the tables yet.
 */
class CreateProductTables implements UpgradeRoutine
{
    use CanInstallTables;

    public function __construct(InstanceProvider $container)
    {
        $this->container = $container;
    }

    /**
     * The release that ships the tables. Unreleased routines target the
     * version bin/build.php holds until the release tag replaces it, as the
     * other routines waiting for this release do.
     */
    public static function getTargetVersion(): string
    {
        return '3.6.263';
    }

    public function up(): void
    {
        $this->createTables();
    }

    protected function getTablesToInstall(): array
    {
        return Installer::TABLES;
    }
}
