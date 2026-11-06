<?php

namespace Siren\Properties\Service\Datastores\ConnectedStoreProduct;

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
use Siren\Properties\Core\Interfaces\PropertyReferenceTable;

/**
 * The products each connected property told Siren Cloud about: one row per
 * property, platform and product. Tenant scoped (orgId).
 *
 * UNIQUE (orgId, propertyId, platform, externalId) makes a product one row,
 * so a property that sends a product twice, or two requests at once, update the
 * same row.
 *
 * Implements {@see PropertyReferenceTable}: its `propertyId` names the property
 * the product belongs to, not where the row came from, so it opts out of
 * property origin-scoping (org scoping still applies).
 */
class ConnectedStoreProductsTable extends Table implements PropertyReferenceTable
{
    use HasTenantColumns;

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
        return 'connected_store_products';
    }

    public function getAlias(): string
    {
        return 'storeproduct';
    }

    public function getTableVersion(): string
    {
        return '2';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('propertyId', 'BIGINT', null, 'NOT NULL'),
            new Column('platform', 'VARCHAR', [20], 'NOT NULL'),
            new Column('externalId', 'VARCHAR', [32], 'NOT NULL'),
            new Column('parentExternalId', 'VARCHAR', [32], 'NULL'),
            new Column('name', 'VARCHAR', [255], 'NOT NULL'),
            new Column('sku', 'VARCHAR', [100], 'NULL'),
            new Column('productType', 'VARCHAR', [40], 'NULL'),
            new Column('status', 'VARCHAR', [20], 'NULL'),
            new Column('editUrl', 'VARCHAR', [500], 'NULL'),
            new Column('syncedAt', 'DATETIME', null, 'NOT NULL'),
            (new DateCreatedFactory())->toColumn(),
            (new DateModifiedFactory())->toColumn(),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index($this->tenantColumns->scopeIndex(['propertyId', 'platform', 'externalId']), 'uniqueStoreProduct', 'UNIQUE'),
            new Index($this->tenantColumns->scopeIndex(['propertyId', 'platform', 'syncedAt']), 'syncedIndex', 'INDEX'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'storeProduct';
    }
}
