<?php

namespace Siren\Reporting\Database\Service\Datastores\CollaboratorActivityPeriod;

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
use Siren\Properties\Core\Interfaces\PropertyColumnProvider;
use Siren\Properties\Service\Traits\HasPropertyColumns;
use Siren\Reporting\Service\Services\ActivityPeriodKeys;

/**
 * Table definition for collaborator activity period aggregates.
 *
 * Stores pre-computed engagement counts grouped by collaborator, activity type,
 * and time period (day or month) for fast activity chart queries.
 *
 * On Siren Cloud each row also carries the Property of the store whose
 * activity it counts, and the unique key includes it, so a collaborator who
 * works with several stores has one row per store and period. A connected
 * store reads only its own rows. Elsewhere there is no Property column.
 */
class CollaboratorActivityPeriodsTable extends Table
{
    use HasTenantColumns;
    use HasPropertyColumns;

    /** The unique key of a table that keeps no store, as on WordPress. */
    public const UNIQUE_INDEX = 'collaboratorActivityPeriodUnique';

    /** The unique key on Siren Cloud, where each store has its own rows. */
    public const STORE_UNIQUE_INDEX = 'collaboratorActivityPeriodStoreUnique';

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
        return $this->mergeTenantColumns(array_merge($this->storeColumns(), [
            (new PrimaryKeyFactory())->toColumn(),
            new Column('collaboratorId', 'BIGINT', null, 'NOT NULL'),
            new Column('activityType', 'VARCHAR', [50], 'NOT NULL'),
            new Column('periodType', 'VARCHAR', [10], 'NOT NULL'),
            new Column('periodValue', 'VARCHAR', [10], 'NOT NULL'),
            new Column('count', 'BIGINT', null, 'NOT NULL DEFAULT 0'),
            (new DateModifiedFactory())->toColumn(),
        ]));
    }

    /**
     * The store column on Siren Cloud. A row that counts no store's activity
     * holds {@see ActivityPeriodKeys::NO_STORE} rather than NULL, so the
     * unique key that ends in it holds for every row. Elsewhere there is no
     * store column.
     *
     * @return Column[]
     */
    protected function storeColumns(): array
    {
        return $this->carriesProperty()
            ? [new Column('propertyId', 'INT', [11], 'NOT NULL DEFAULT ' . ActivityPeriodKeys::NO_STORE)]
            : [];
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices($this->mergePropertyIndices([
            new Index(['collaboratorId'], 'collaboratorIdIndex', 'INDEX'),
            $this->carriesProperty()
                ? new Index(['collaboratorId', 'activityType', 'periodType', 'periodValue', 'propertyId'], self::STORE_UNIQUE_INDEX, 'UNIQUE')
                : new Index(['collaboratorId', 'activityType', 'periodType', 'periodValue'], self::UNIQUE_INDEX, 'UNIQUE'),
        ]));
    }

    public function getSingularUnprefixedName(): string
    {
        return 'collaborator_activity_period';
    }
}
