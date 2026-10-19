<?php

namespace Siren\Transactions\Database\Service\Datastores\TransactionDetail;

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
use Siren\Transactions\Core\Models\TransactionDetail;
use Siren\Organizations\Service\Traits\HasTenantColumns;

class TransactionDetailsTable extends Table
{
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
        return 'transactionDetails';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'trandet';
    }

    public function getTableVersion(): string
    {
        return '4';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('transactionId', 'BIGINT', null, 'NOT NULL'),
            new Column('name', 'VARCHAR', [TransactionDetail::TEXT_MAX_LENGTH], "NOT NULL DEFAULT ''"),
            new Column('description', 'VARCHAR', [TransactionDetail::TEXT_MAX_LENGTH], "NOT NULL DEFAULT ''"),
            new Column('type','VARCHAR',[TransactionDetail::TEXT_MAX_LENGTH]),
            new Column('value', 'BIGINT'),
            new Column('quantity', 'BIGINT'),
            new Column('units', 'VARCHAR', [TransactionDetail::TEXT_MAX_LENGTH], 'NOT NULL'),
        ]);
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['transactionId'], 'ConversionIndex', 'INDEX'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'transactionDetail';
    }
}
