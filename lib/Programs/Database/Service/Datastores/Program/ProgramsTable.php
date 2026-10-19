<?php

namespace Siren\Programs\Database\Service\Datastores\Program;

use Siren\Programs\Core\Models\Program;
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
    /*
     * Lengths of the text columns that API fields are stored in. The column
     * definitions below and the request validations both read them, so the
     * limit the API enforces cannot drift from the column.
     */
    public const NAME_LENGTH = Program::NAME_LENGTH;
    public const DESCRIPTION_LENGTH = Program::DESCRIPTION_LENGTH;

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
            new Column('name', 'VARCHAR', [self::NAME_LENGTH], 'NOT NULL'),
            new Column('description', 'VARCHAR', [self::DESCRIPTION_LENGTH], 'NOT NULL'),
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
