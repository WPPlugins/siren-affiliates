<?php

namespace Siren\Inbound\Service\Datastores\InboundDeliveryReceipt;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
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
 * What reached each inbound connection, one row per event type, scoped per org.
 *
 * `connectionId` is the connection's row in the inbound connections table.
 * Disconnecting deletes that row, and a reconnect gets a new one, so the
 * receipts of an old connection never show on a new one. Their rows are
 * deleted with the connection.
 *
 * @see \Siren\Inbound\Core\Models\InboundDeliveryReceipt
 */
class InboundDeliveryReceiptsTable extends Table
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
        return 'inbound_delivery_receipts';
    }

    public function getAlias(): string
    {
        return 'idr';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('connectionId', 'INT', [11], 'NOT NULL'),
            new Column('topic', 'VARCHAR', [128], "NOT NULL DEFAULT ''"),
            new Column('firstVerifiedAt', 'BIGINT', null, 'NULL DEFAULT NULL'),
            new Column('lastVerifiedAt', 'BIGINT', null, 'NULL DEFAULT NULL'),
            new Column('sender', 'VARCHAR', [255], 'NULL DEFAULT NULL'),
            new Column('lastRefusedAt', 'BIGINT', null, 'NULL DEFAULT NULL'),
            new Column('refusedReason', 'VARCHAR', [32], 'NULL DEFAULT NULL'),
            new Column('refusedSender', 'VARCHAR', [255], 'NULL DEFAULT NULL'),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index($this->tenantColumns->scopeIndex(['connectionId', 'topic']), 'uniqueReceipt', 'UNIQUE'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'inbound_delivery_receipt';
    }
}
