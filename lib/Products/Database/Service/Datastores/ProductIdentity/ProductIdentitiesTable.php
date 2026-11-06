<?php

namespace Siren\Products\Database\Service\Datastores\ProductIdentity;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;
use Siren\Products\Core\Models\Product;
use Siren\Products\Core\Models\ProductIdentity;
use Siren\Properties\Core\Interfaces\PropertyReferenceTable;
use Siren\StoreRecords\Service\Traits\HasStoreIdentityColumns;

/**
 * The store listings of Siren products, one row for each
 * ({@see ProductIdentity}), with the column set every identity table shares.
 *
 * One store listing is one row, by the platform key. Names and SKUs repeat
 * across unrelated products, so neither is unique. They are indexed so that
 * a match suggestion is a lookup, not a scan.
 *
 * Implements {@see PropertyReferenceTable}: `propertyId` names the store the
 * listing belongs to, not where the row came from, so it opts out of Property
 * origin scoping. Org scoping still applies.
 */
class ProductIdentitiesTable extends Table implements PropertyReferenceTable
{
    use HasTenantColumns;
    use HasStoreIdentityColumns;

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
        return 'productIdentities';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'productIdentity';
    }

    public function getAlias(): string
    {
        return 'productident';
    }

    public function getTableVersion(): string
    {
        return '2';
    }

    /**
     * @return Column[]
     */
    public function getColumns(): array
    {
        return $this->storeIdentityColumns('productId', [
            // The name this store last reported, and its normalized key.
            new Column('name', 'VARCHAR', [Product::NAME_LENGTH], "NOT NULL DEFAULT ''"),
            new Column('nameKey', 'VARCHAR', [Product::NAME_LENGTH], "NOT NULL DEFAULT ''"),
            // The store's SKU when the product has exactly one.
            new Column('sku', 'VARCHAR', [ProductIdentity::SKU_LENGTH], "NOT NULL DEFAULT ''"),
            // Siren's clock, when a save, import, webhook or sale last confirmed the listing.
            new Column('lastSeenAt', 'DATETIME', null, 'DEFAULT NULL'),
            new Column('parentPlatformId', 'VARCHAR', [191], 'DEFAULT NULL'),
        ]);
    }

    /**
     * @return Index[]
     */
    public function getIndices(): array
    {
        return $this->storeIdentityIndices('productId', [
            // The same SKU or name at other stores, for match suggestions.
            new Index($this->tenantColumns->scopeIndex(['sku']), 'skuIndex', 'INDEX'),
            new Index($this->tenantColumns->scopeIndex(['nameKey']), 'nameKeyIndex', 'INDEX'),
            // A store's listings by when they were last seen, for the prune that ends an import.
            new Index($this->tenantColumns->scopeIndex(['propertyId', 'integration', 'lastSeenAt']), 'lastSeenIndex', 'INDEX'),
        ]);
    }
}
