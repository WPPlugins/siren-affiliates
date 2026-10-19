<?php

namespace Siren\Collaborators\Database\Service\Datastores\CollaboratorAliases;

use Siren\Collaborators\Core\Models\Alias;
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

    /** Name of the unique index that gives each code of a type one holder. */
    public const HOLDER_INDEX = 'aliasHolder';

    /** Longest code the table holds. Request validation reads it from here. */
    public const CODE_LENGTH = Alias::CODE_LENGTH;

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
        return '5';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            new Column('code', 'VARCHAR', [self::CODE_LENGTH], 'NOT NULL'),
            new Column('type', 'VARCHAR', [100], 'NOT NULL'),
            new Column('collaboratorId', 'BIGINT', null, 'NOT NULL'),
            new Column('dateIssued', 'TIMESTAMP', null, 'NOT NULL DEFAULT CURRENT_TIMESTAMP')
        ]);
    }


    public function getIndices(): array
    {
        $identity = ['code', 'type', 'collaboratorId', 'dateIssued'];

        return $this->mergeTenantIndices([
            // One holder per code and type within an organization. Without it
            // two collaborators could hold the same tracking code, and a visit
            // through that code was credited to whoever claimed it last.
            //
            // The table collation is case-insensitive, so `ABC` and `abc` are
            // the same code here, as they already were for every lookup.
            //
            // CREATE TABLE gives the index to a new install. An existing table
            // gets it from the installer, once the duplicate check has passed.
            // @see \Siren\Collaborators\Core\Services\AliasDuplicateAudit
            new Index($this->tenantColumns->scopeIndex(['type', 'code']), self::HOLDER_INDEX, 'UNIQUE'),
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
