<?php

namespace Siren\Transactions\Database\Service\Datastores\Transaction;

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

class TransactionsTable extends Table
{
    /** Finds the sales recorded on an opportunity. */
    public const OPPORTUNITY_INDEX = 'opportunityIndex';

    /** Lists a store's sales by date, and totals them over a period. */
    public const STORE_DATE_INDEX = 'storeDateIndex';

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
        return 'transactions';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'tran';
    }

    public function getTableVersion(): string
    {
        return '6';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns($this->mergePropertyColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('status', 'VARCHAR', [255]),
            // Whether an admin sent the sale as a test. See TestSaleContext.
            new Column('isTest', 'TINYINT', [1], 'NOT NULL DEFAULT 0'),
            // The opportunity the sale was recorded on, or NULL when nothing
            // tied the order to a shopper Siren tracks. See RecordSale.
            new Column('opportunityId', 'BIGINT', null, 'NULL DEFAULT NULL'),
            (new DateCreatedFactory())->toColumn()
        ]));
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices($this->mergePropertyIndices([
            new Index($this->tenantColumns->scopeIndex(['opportunityId']), self::OPPORTUNITY_INDEX, 'INDEX'),
            // Every store order is a transaction, so a large store's list and
            // any period total read this rather than every row.
            new Index($this->tenantColumns->scopeIndex([...$this->propertyColumnNames(), 'dateCreated']), self::STORE_DATE_INDEX, 'INDEX'),
        ]));
    }

    /**
     * The Property columns this table carries, by name.
     *
     * @return string[]
     */
    protected function propertyColumnNames(): array
    {
        return array_map(fn(Column $column): string => $column->getName(), $this->propertyColumns->getColumns());
    }

    public function getSingularUnprefixedName(): string
    {
        return 'transaction';
    }
}
