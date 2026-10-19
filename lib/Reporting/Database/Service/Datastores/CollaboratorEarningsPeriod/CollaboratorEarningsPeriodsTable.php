<?php

namespace Siren\Reporting\Database\Service\Datastores\CollaboratorEarningsPeriod;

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
 * Table definition for collaborator earnings period aggregates.
 *
 * Stores pre-computed earnings totals grouped by collaborator, currency,
 * and time period (day or month) for fast chart queries.
 */
class CollaboratorEarningsPeriodsTable extends Table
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
        return 'collaborator_earnings_periods';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'cepr';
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
            new Column('currency', 'VARCHAR', [10], 'NOT NULL'),
            new Column('periodType', 'VARCHAR', [10], 'NOT NULL'),
            new Column('periodValue', 'VARCHAR', [10], 'NOT NULL'),
            new Column('totalValue', 'BIGINT', null, 'NOT NULL DEFAULT 0'),
            (new DateModifiedFactory())->toColumn(),
        ]);
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['collaboratorId'], 'collaboratorIdIndex', 'INDEX'),
            new Index(['collaboratorId', 'currency', 'periodType', 'periodValue'], 'collaboratorPeriodUnique', 'UNIQUE'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'collaborator_earnings_period';
    }
}
