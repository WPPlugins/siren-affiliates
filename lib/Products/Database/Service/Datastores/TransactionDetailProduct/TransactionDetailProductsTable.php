<?php

namespace Siren\Products\Database\Service\Datastores\TransactionDetailProduct;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Columns\DateCreatedFactory;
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
 * Sale lines' links to Siren products, one row for each line and product
 * ({@see \Siren\Products\Core\Models\TransactionDetailProduct}).
 *
 * A line links a product once, by the link key. A bundle line links several
 * products. The transaction details table itself is never altered, which
 * matters on Siren Cloud, where it is large and its columns sync at boot.
 */
class TransactionDetailProductsTable extends Table
{
    use HasTenantColumns;

    /** The unique index on the sale line and the product. */
    public const LINK_KEY_INDEX = 'linkKey';

    public function __construct(
        HasLocalDatabasePrefix  $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider      $charsetProvider,
        HasCollateProvider      $collateProvider,
        TableSchemaService      $tableSchemaService,
        TenantColumnProvider    $tenantColumns
    ) {
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService);
        $this->tenantColumns = $tenantColumns;
    }

    public function getUnprefixedName(): string
    {
        return 'transactionDetailProducts';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'transactionDetailProduct';
    }

    public function getAlias(): string
    {
        return 'detailproduct';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    /**
     * @return Column[]
     */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('transactionDetailId', 'BIGINT', null, 'NOT NULL'),
            new Column('productId', 'BIGINT', null, 'NOT NULL'),
            // NULL for a product sold with no store listing.
            new Column('productIdentityId', 'BIGINT', null, 'DEFAULT NULL'),
            (new DateCreatedFactory())->toColumn(),
        ]);
    }

    /**
     * @return Index[]
     */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index($this->tenantColumns->scopeIndex(['transactionDetailId', 'productId']), self::LINK_KEY_INDEX, 'UNIQUE'),
            // A product's sales, and the sales a listing carries when it is split off.
            new Index(['productId'], 'productIndex', 'INDEX'),
            new Index(['productIdentityId'], 'productIdentityIndex', 'INDEX'),
        ]);
    }
}
