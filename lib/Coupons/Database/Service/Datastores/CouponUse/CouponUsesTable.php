<?php

namespace Siren\Coupons\Database\Service\Datastores\CouponUse;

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
 * The uses of Siren coupons, one row for each
 * ({@see \Siren\Coupons\Core\Models\CouponUse}).
 *
 * A store copy is used once on a sale: the use key is unique on the identity
 * and the transaction. A use made at the cart has no transaction yet, and a
 * unique index lets any number of NULLs through, so those never collide.
 */
class CouponUsesTable extends Table
{
    use HasTenantColumns;

    /** The unique index on the identity and the transaction. */
    public const USE_KEY_INDEX = 'useKey';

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
        return 'couponUses';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'couponUse';
    }

    public function getAlias(): string
    {
        return 'couponuse';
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
            new Column('couponId', 'BIGINT', null, 'NOT NULL'),
            new Column('couponIdentityId', 'BIGINT', null, 'NOT NULL'),
            new Column('opportunityId', 'BIGINT', null, 'DEFAULT NULL'),
            // NULL until the sale is recorded.
            new Column('transactionId', 'BIGINT', null, 'DEFAULT NULL'),
            (new DateCreatedFactory())->toColumn(),
        ]);
    }

    /**
     * @return Index[]
     */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index($this->tenantColumns->scopeIndex(['couponIdentityId', 'transactionId']), self::USE_KEY_INDEX, 'UNIQUE'),
            new Index(['couponId', 'dateCreated'], 'couponIndex', 'INDEX'),
            new Index(['opportunityId'], 'opportunityIndex', 'INDEX'),
            new Index(['transactionId'], 'transactionIndex', 'INDEX'),
        ]);
    }
}
