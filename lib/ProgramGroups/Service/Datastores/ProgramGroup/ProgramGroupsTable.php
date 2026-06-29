<?php

namespace Siren\ProgramGroups\Service\Datastores\ProgramGroup;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;

class ProgramGroupsTable extends Table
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
        return 'pggrp';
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
            (new PrimaryKeyFactory())->toColumn(),
            new Column('name', 'VARCHAR', [255], 'NOT NULL'),
            new Column('description', 'VARCHAR', [255], 'NOT NULL'),
            new Column('sorter', 'VARCHAR', [255], 'NOT NULL'),
        ]);
    }

    /**
     * @inheritDoc
     */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([]);
    }

    /**
     * @inheritDoc
     */
    public function getSingularUnprefixedName(): string
    {
        return 'program_group';
    }

    /**
     * @inheritDoc
     */
    public function getUnprefixedName(): string
    {
        return 'program_groups';
    }
}
