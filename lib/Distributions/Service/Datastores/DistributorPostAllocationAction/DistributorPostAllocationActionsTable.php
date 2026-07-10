<?php

namespace Siren\Distributions\Service\Datastores\DistributorPostAllocationAction;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;

/**
 * Junction `(orgId, distributorId, actionType)` binding
 * {@see \Siren\Distributions\Core\Models\Distributor} to a registered
 * {@see \Siren\Distributions\Core\Interfaces\PostAllocationActionStrategy}.
 *
 * Twin of {@see \Siren\Programs\Service\Datastores\ProgramPostConversionAction\ProgramPostConversionActionsTable}.
 */
class DistributorPostAllocationActionsTable extends Table
{
    use HasTenantColumns;

    public function __construct(
        HasLocalDatabasePrefix  $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider      $charsetProvider,
        HasCollateProvider      $collateProvider,
        TableSchemaService      $tableSchemaService,
        TenantColumnProvider    $tenantColumns
    ) {
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService);
        $this->tenantColumns = $tenantColumns;
    }

    public function getAlias(): string
    {
        return 'dpaa';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('distributorId', 'BIGINT', null, 'NOT NULL'),
            new Column('actionType', 'VARCHAR', [255], 'NOT NULL'),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['distributorId'], 'distributorIdIndex', 'INDEX'),
            new Index(['distributorId', 'actionType'], null, 'UNIQUE'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'distributor_post_allocation_action';
    }

    public function getUnprefixedName(): string
    {
        return 'distributor_post_allocation_actions';
    }
}
