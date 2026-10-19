<?php

namespace Siren\Transactions\Database\Service\UpgradeRoutines;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Update\Interfaces\UpgradeRoutine;
use Siren\Transactions\Database\Service\Datastores\TransactionDetailAttribute\TransactionDetailAttributesTable;

class InstallTransactionAttributesTable implements UpgradeRoutine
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
            TransactionDetailAttributesTable::class,
        ];
    }
}