<?php

namespace Siren\Distributions\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Distributions\Service\Datastores\Allocation\AllocationsTable;
use Siren\Distributions\Service\Datastores\Distribution\DistributionsTable;
use Siren\Distributions\Service\Datastores\DistributionTransactionCompiler\DistributionTransactionCompilersTable;

class InstallDistributionService implements UpgradeRoutine
{
    use CanInstallTables;

    public function __construct(InstanceProvider $container)
    {
        $this->container = $container;
    }

    protected function getTablesToInstall(): array
    {
        return [
            DistributionsTable::class,
            AllocationsTable::class,
            DistributionTransactionCompilersTable::class
        ];
    }

    public static function getTargetVersion(): string
    {
        return '1.2.0';
    }

    public function up(): void
    {
        $this->createTables();
    }
}