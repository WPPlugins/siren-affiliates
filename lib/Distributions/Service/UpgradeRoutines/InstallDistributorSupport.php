<?php

namespace Siren\Distributions\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Distributions\Service\Datastores\CollaboratorsDistributors\CollaboratorsDistributorsTable;
use Siren\Distributions\Service\Datastores\Distributor\DistributorsTable;
use Siren\Distributions\Service\Datastores\DistributorMetricType\DistributorMetricTypesTable;

class InstallDistributorSupport implements UpgradeRoutine
{
    use CanInstallTables;

    public function __construct(InstanceProvider $container)
    {
        $this->container = $container;
    }

    public static function getTargetVersion(): string
    {
        return '1.2.0';
    }

    public function up(): void
    {
        $this->createTables();
    }

    protected function getTablesToInstall(): array
    {
        return [
            DistributorsTable::class,
            DistributorMetricTypesTable::class,
            CollaboratorsDistributorsTable::class,
        ];
    }
}
