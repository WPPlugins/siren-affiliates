<?php

namespace Siren\Coupons\Database\Service\Datastores\Coupon;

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
use Siren\Coupons\Core\Models\Coupon;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;

/**
 * Siren's own coupons, one row for each ({@see Coupon}).
 *
 * The code has no unique key: each store's "SAVE20" is its own coupon until
 * a merchant merges them. The table collation compares codes without regard
 * to case, as the aliases table does.
 */
class CouponsTable extends Table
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
        return 'coupons';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'coupon';
    }

    public function getAlias(): string
    {
        return 'coupon';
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
            new Column('code', 'VARCHAR', [Coupon::CODE_LENGTH], 'NOT NULL'),
            // The linked collaborator. NULL when no one is linked.
            new Column('holderId', 'BIGINT', null, 'DEFAULT NULL'),
            // The surviving coupon, once a merchant merged this one into it.
            new Column('mergedIntoId', 'BIGINT', null, 'DEFAULT NULL'),
            // Only a store credit coupon has a currency.
            new Column('currency', 'VARCHAR', [Coupon::CURRENCY_LENGTH], 'DEFAULT NULL'),
            (new DateCreatedFactory())->toColumn(),
            (new DateModifiedFactory())->toColumn(),
        ]);
    }

    /**
     * @return Index[]
     */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index($this->tenantColumns->scopeIndex(['code']), 'codeIndex', 'INDEX'),
            // A collaborator's coupons, and a credit code by collaborator and currency.
            new Index(['holderId', 'currency'], 'holderIndex', 'INDEX'),
            new Index(['mergedIntoId'], 'mergedIntoIndex', 'INDEX'),
        ]);
    }
}
