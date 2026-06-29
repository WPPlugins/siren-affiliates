<?php

namespace Siren\Metrics\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Metrics\Service\Datastores\Metric\MetricsTable;

class InstallMetricService implements UpgradeRoutine
{
    use CanInstallTables;

    public function __construct(InstanceProvider $container)
    {
        $this->container = $container;
    }

    protected function getTablesToInstall(): array
    {
        return [
            MetricsTable::class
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