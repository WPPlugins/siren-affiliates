<?php

namespace Siren\ProgramGroups\Service\Datastores\ProgramsProgramGroups;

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

class ProgramsProgramGroupsTable extends Table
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

    /**
     * @inheritDoc
     */
    public function getAlias(): string
    {
        return 'pgmpggrp';
    }

    /**
     * @inheritDoc
     */
    public function getTableVersion(): string
    {
        return '3';
    }

    /**
     * @inheritDoc
     */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            new Column('programId', 'BIGINT', null, 'NOT NULL'),
            new Column('groupId', 'BIGINT', null, 'NOT NULL'),
        ]);
    }

    /**
     * @inheritDoc
     */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['programId'], 'programIdIndex', 'PRIMARY KEY'),
            new Index(['groupId'], 'groupIdIndex', 'INDEX'),
        ]);
    }

    /**
     * @inheritDoc
     */
    public function getUnprefixedName(): string
    {
        return 'programs_program_groups';
    }

    /**
     * @inheritDoc
     */
    public function getSingularUnprefixedName(): string
    {
        return 'program_program_group';
    }
}
