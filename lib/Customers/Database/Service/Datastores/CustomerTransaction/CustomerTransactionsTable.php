<?php

namespace Siren\Customers\Database\Service\Datastores\CustomerTransaction;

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
 * The links from sales to customers, one row for each
 * ({@see \Siren\Customers\Core\Models\CustomerTransaction}). A sale has one
 * customer, which the transaction key holds.
 */
class CustomerTransactionsTable extends Table
{
    use HasTenantColumns;

    /** The unique index that keeps one row for each transactionId. */
    public const TRANSACTION_KEY_INDEX = 'transactionKey';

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
        return 'customerTransactions';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'customerTransaction';
    }

    public function getAlias(): string
    {
        return 'custtxn';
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
            new Column('transactionId', 'BIGINT', null, 'NOT NULL'),
            new Column('customerId', 'BIGINT', null, 'NOT NULL'),
            new Column('customerIdentityId', 'BIGINT', null, 'DEFAULT NULL'),
            (new DateCreatedFactory())->toColumn(),
        ]);
    }

    /**
     * @return Index[]
     */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index($this->tenantColumns->scopeIndex(['transactionId']), self::TRANSACTION_KEY_INDEX, 'UNIQUE'),
            new Index(['customerId'], 'customerIndex', 'INDEX'),
        ]);
    }
}
