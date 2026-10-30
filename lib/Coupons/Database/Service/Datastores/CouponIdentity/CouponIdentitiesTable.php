<?php

namespace Siren\Coupons\Database\Service\Datastores\CouponIdentity;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Coupons\Core\Models\Coupon;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;
use Siren\Properties\Core\Interfaces\PropertyReferenceTable;
use Siren\StoreRecords\Service\Traits\HasStoreIdentityColumns;

/**
 * The store copies of Siren coupons, one row for each
 * ({@see \Siren\Coupons\Core\Models\CouponIdentity}), with the column set
 * every identity table shares.
 *
 * One store coupon is one row, by the platform key. A code or binding code
 * belongs to one live row at a store, which the database handler enforces
 * under a lock, because a deleted row keeps its code.
 *
 * Implements {@see PropertyReferenceTable}: `propertyId` names the store the
 * coupon belongs to, not where the row came from, so it opts out of Property
 * origin scoping. Org scoping still applies.
 */
class CouponIdentitiesTable extends Table implements PropertyReferenceTable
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
        return 'couponIdentities';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'couponIdentity';
    }

    public function getAlias(): string
    {
        return 'couponident';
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
        return $this->storeIdentityColumns('couponId', [
            // The code at this store. Empty while Siren knows only the binding code.
            new Column('code', 'VARCHAR', [Coupon::CODE_LENGTH], "NOT NULL DEFAULT ''"),
            // The value a sale names the coupon by when it differs from the code.
            new Column('bindingCode', 'VARCHAR', [Coupon::CODE_LENGTH], "NOT NULL DEFAULT ''"),
        ]);
    }

    /**
     * @return Index[]
     */
    public function getIndices(): array
    {
        return $this->storeIdentityIndices('couponId', [
            // A sale's code at its store, and the same code across stores.
            new Index($this->tenantColumns->scopeIndex(['code', 'propertyId', 'integration']), 'codeIndex', 'INDEX'),
            new Index($this->tenantColumns->scopeIndex(['bindingCode', 'propertyId', 'integration']), 'bindingCodeIndex', 'INDEX'),
        ]);
    }
}
