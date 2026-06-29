<?php

namespace Siren\Distributions\Service\Datastores\CollaboratorsDistributors;

use Siren\Vendor\PHPNomad\Database\Abstracts\JunctionTable;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Service\Datastores\Collaborator\CollaboratorsTable;
use Siren\Distributions\Service\Datastores\Distributor\DistributorsTable;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;

class CollaboratorsDistributorsTable extends JunctionTable
{
    use HasTenantColumns;

    public function __construct(
        HasLocalDatabasePrefix  $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider      $charsetProvider,
        HasCollateProvider      $collateProvider,
        TableSchemaService      $tableSchemaService,
        CollaboratorsTable      $leftTable,
        DistributorsTable       $rightTable,
        LoggerStrategy          $loggerStrategy,
        TenantColumnProvider    $tenantColumns
    )
    {
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService, $leftTable, $rightTable, $loggerStrategy);
        $this->tenantColumns = $tenantColumns;
    }

    public function getTableVersion(): string
    {
        return '3';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'collaboratorsDistributors';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns(parent::getColumns());
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices(parent::getIndices());
    }
}
