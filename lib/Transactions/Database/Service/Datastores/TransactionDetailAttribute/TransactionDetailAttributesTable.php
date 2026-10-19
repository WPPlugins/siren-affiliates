<?php

namespace Siren\Transactions\Database\Service\Datastores\TransactionDetailAttribute;

use Siren\Transactions\Core\Models\TransactionDetailAttribute;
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

class TransactionDetailAttributesTable extends Table
{
    /*
     * Lengths of the text columns that API fields are stored in. The column
     * definitions below and the request validations both read them, so the
     * limit the API enforces cannot drift from the column.
     */
    public const DETAIL_KEY_LENGTH = TransactionDetailAttribute::DETAIL_KEY_LENGTH;
    public const VALUE_LENGTH = TransactionDetailAttribute::VALUE_LENGTH;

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
        return 'transactionDetailAttributes';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'trandetat';
    }

    public function getTableVersion(): string
    {
        return '3';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            new Column('transactionDetailId', 'BIGINT', null, 'NOT NULL'),
            new Column('detailKey', 'VARCHAR', [self::DETAIL_KEY_LENGTH], 'NOT NULL'),
            new Column('value', 'VARCHAR', [self::VALUE_LENGTH], 'NOT NULL'),
        ]);
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['transactionDetailId', 'detailKey'], '', 'PRIMARY KEY'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'transactionDetailAttribute';
    }
}
