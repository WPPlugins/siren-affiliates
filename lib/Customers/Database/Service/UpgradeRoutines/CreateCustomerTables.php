<?php

namespace Siren\Customers\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Customers\Database\Service\Installer;

/**
 * Creates the customer tables on a site that updates to the release that
 * adds them. Safe to repeat: a table that exists is left as it is.
 */
class CreateCustomerTables implements UpgradeRoutine
{
    use CanInstallTables;

    public function __construct(InstanceProvider $container)
    {
        $this->container = $container;
    }

    /**
     * The release that adds the customer tables.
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
