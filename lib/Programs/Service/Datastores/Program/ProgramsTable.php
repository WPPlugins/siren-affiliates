<?php

namespace Siren\Programs\Service\Datastores\Program;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateModifiedFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\PrimaryKeyFactory;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;

class ProgramsTable extends Table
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
        return 'pgm';
    }

    public function getTableVersion(): string
    {
        return '3';
    }

    /**
     * Returns the database column definitions for the programs table.
     *
     * Defines columns for program metadata including name, description, incentive configuration, status tracking, and timestamp fields.
     *
     * @return array<Column> Array of Column objects defining the table schema
     */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('name', 'VARCHAR', [255], 'NOT NULL'),
            new Column('description', 'VARCHAR', [255], 'NOT NULL'),
            new Column('incentiveType', 'VARCHAR', [255], 'NOT NULL'),
            new Column('incentiveResolverType', 'VARCHAR', [255], 'NOT NULL'),
            new Column('status', 'VARCHAR', [255], 'NOT NULL'),
            new Column('units', 'VARCHAR', [255], 'NOT NULL'),
            (new DateCreatedFactory())->toColumn(),
            (new DateModifiedFactory())->toColumn()
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([]);
    }

    public function getUnprefixedName(): string
    {
        return 'programs';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'program';
    }
}
