<?php

namespace Siren\Reporting\Service\Datastores\CollaboratorActivityPeriod;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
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

/**
 * Table definition for collaborator activity period aggregates.
 *
 * Stores pre-computed engagement counts grouped by collaborator, activity type,
 * and time period (day or month) for fast activity chart queries.
 */
class CollaboratorActivityPeriodsTable extends Table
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

    /** @inheritdoc */
    public function getUnprefixedName(): string
    {
        return 'collaborator_activity_periods';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'capr';
    }

    public function getTableVersion(): string
    {
        return '3';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('collaboratorId', 'BIGINT', null, 'NOT NULL'),
            new Column('activityType', 'VARCHAR', [50], 'NOT NULL'),
            new Column('periodType', 'VARCHAR', [10], 'NOT NULL'),
            new Column('periodValue', 'VARCHAR', [10], 'NOT NULL'),
            new Column('count', 'BIGINT', null, 'NOT NULL DEFAULT 0'),
            (new DateModifiedFactory())->toColumn(),
        ]);
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['collaboratorId'], 'collaboratorIdIndex', 'INDEX'),
            new Index(['collaboratorId', 'activityType', 'periodType', 'periodValue'], 'collaboratorActivityPeriodUnique', 'UNIQUE'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'collaborator_activity_period';
    }
}
