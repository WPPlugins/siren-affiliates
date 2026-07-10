<?php

namespace Siren\Distributions\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\Distributions\Service\Datastores\Allocation\AllocationsTable;
use Siren\Distributions\Service\Datastores\CollaboratorsDistributors\CollaboratorsDistributorsTable;
use Siren\Distributions\Service\Datastores\Distribution\DistributionsTable;
use Siren\Distributions\Service\Datastores\DistributionTransactionCompiler\DistributionTransactionCompilersTable;
use Siren\Distributions\Service\Datastores\Distributor\DistributorsTable;
use Siren\Distributions\Service\Datastores\DistributorMetricType\DistributorMetricTypesTable;
use Siren\Distributions\Service\Datastores\DistributorPostAllocationAction\DistributorPostAllocationActionsTable;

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
            DistributionsTable::class,
            AllocationsTable::class,
            DistributionTransactionCompilersTable::class,
            DistributorsTable::class,
            DistributorMetricTypesTable::class,
            DistributorPostAllocationActionsTable::class,
            CollaboratorsDistributorsTable::class,
        ];
    }
}