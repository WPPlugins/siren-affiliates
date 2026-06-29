<?php

namespace Siren\Collaborators\Service\Datastores\CollaboratorAliases;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;

class CollaboratorAliasesTable extends Table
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
        return 'collabal';
    }

    public function getTableVersion(): string
    {
        return '3';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            new Column('code', 'VARCHAR', [255], 'NOT NULL'),
            new Column('type', 'VARCHAR', [20], 'NOT NULL'),
            new Column('collaboratorId', 'BIGINT', null, 'NOT NULL'),
            new Column('dateIssued', 'TIMESTAMP', null, 'NOT NULL DEFAULT CURRENT_TIMESTAMP')
        ]);
    }


    public function getIndices(): array
    {
        $identity = ['code', 'type', 'collaboratorId', 'dateIssued'];

        return $this->mergeTenantIndices([
            new Index(['code', 'type', 'dateIssued DESC'], 'codeIndex', 'INDEX'),
            new Index(['collaboratorId', 'type', 'dateIssued DESC'], 'collaboratorIndex', 'INDEX'),
            new Index($identity, '', 'PRIMARY KEY')
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'alias';
    }

    public function getUnprefixedName(): string
    {
        return 'aliases';
    }
}
