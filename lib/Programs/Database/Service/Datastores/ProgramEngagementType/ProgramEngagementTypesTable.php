<?php

namespace Siren\Programs\Database\Service\Datastores\ProgramEngagementType;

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

class ProgramEngagementTypesTable extends Table
{
    use HasTenantColumns;

    public function __construct(
        HasLocalDatabasePrefix  $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider      $charsetProvider,
        HasCollateProvider      $collateProvider,
        TableSchemaService      $tableSchemaService,
        TenantColumnProvider    $tenantColumns
    )
    {
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService);
        $this->tenantColumns = $tenantColumns;
    }

    public function getAlias(): string
    {
        return 'pgmet';
    }

    public function getTableVersion(): string
    {
        return '4';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('programId', 'BIGINT', null, 'NOT NULL'),
            new Column('engagementType', 'VARCHAR', [255], 'NOT NULL'),
            new Column('calculationType', 'VARCHAR', [64], "NOT NULL DEFAULT 'fixed'"),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['programId'], 'programIdIndex', 'INDEX'),
            new Index(['programId', 'engagementType'], null, 'UNIQUE')
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'program_engagement_type';
    }

    public function getUnprefixedName(): string
    {
        return 'program_engagement_types';
    }
}
