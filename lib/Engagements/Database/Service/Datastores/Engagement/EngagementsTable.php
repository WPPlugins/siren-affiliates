<?php

namespace Siren\Engagements\Database\Service\Datastores\Engagement;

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
use Siren\Properties\Core\Interfaces\PropertyColumnProvider;
use Siren\Properties\Service\Traits\HasPropertyColumns;

class EngagementsTable extends Table
{
    use HasTenantColumns;
    use HasPropertyColumns;

    public function __construct(
        HasLocalDatabasePrefix  $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider      $charsetProvider,
        HasCollateProvider      $collateProvider,
        TableSchemaService      $tableSchemaService,
        TenantColumnProvider    $tenantColumns,
        PropertyColumnProvider  $propertyColumns
    )
    {
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService);
        $this->tenantColumns = $tenantColumns;
        $this->propertyColumns = $propertyColumns;
    }

    /** @inheritdoc */
    public function getUnprefixedName(): string
    {
        return 'engagements';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'eng';
    }

    public function getTableVersion(): string
    {
        return '5';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns($this->mergePropertyColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('opportunityId', 'BIGINT', null, 'NOT NULL'),
            new Column('programId', 'BIGINT', null, 'NOT NULL'),
            new Column('collaboratorId', 'BIGINT', null, 'NOT NULL'),
            new Column('score', 'BIGINT', null, 'NOT NULL'),
            new Column('status','VARCHAR',[255],'NOT NULL'),
            // Provenance for billing. Engine-produced rows default to 'engine';
            // the migration import stamps 'migration' so the month-close recount
            // can exclude copied-in history. See ActivitySource.
            new Column('source', 'VARCHAR', [32], "NOT NULL DEFAULT 'engine'"),
            // The raw trigger id that opened the engagement, from TriggerCatalog.
            // NULL on rows from before capture, and on migrated rows.
            new Column('triggerType', 'VARCHAR', [64], 'NULL DEFAULT NULL'),
            (new DateCreatedFactory())->toColumn(),
            (new DateModifiedFactory())->toColumn()
        ]));
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices($this->mergePropertyIndices([
            new Index(['opportunityId'], 'opportunityIndex', 'INDEX'),
            new Index(['programId'], 'collaboratorGroupIndex', 'INDEX'),
            new Index(['collaboratorId'], 'collaboratorIndex', 'INDEX')
        ]));
    }

    public function getSingularUnprefixedName(): string
    {
        return 'engagement';
    }
}
