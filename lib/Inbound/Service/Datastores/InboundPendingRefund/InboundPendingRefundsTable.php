<?php

namespace Siren\Inbound\Service\Datastores\InboundPendingRefund;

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
 * Refunds that arrived before the orders they refund, scoped per org.
 *
 * One row per id the order may be recorded under. The rows of a refund are
 * replayed and deleted when its order is recorded. Rows whose order never
 * comes, such as the refund of a charge no collaborator referred, are deleted
 * after {@see \Siren\Inbound\Service\Services\PendingRefundService::KEEP_DAYS}
 * days. The org eraser finds the table by its `orgId` column. The order's
 * Property is part of `orderType`, so the table has no `propertyId` column of
 * its own. `payload` holds only what the refund rules read.
 *
 * @see \Siren\Inbound\Core\Models\InboundPendingRefund
 */
class InboundPendingRefundsTable extends Table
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
        return 'inbound_pending_refunds';
    }

    public function getAlias(): string
    {
        return 'ipr';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('sourceSlug', 'VARCHAR', [64], 'NOT NULL'),
            new Column('eventType', 'VARCHAR', [191], 'NOT NULL'),
            new Column('orderType', 'VARCHAR', [255], 'NOT NULL'),
            new Column('orderId', 'VARCHAR', [191], 'NOT NULL'),
            new Column('refundKey', 'CHAR', [40], 'NOT NULL'),
            new Column('payload', 'TEXT'),
            (new DateCreatedFactory())->toColumn(),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['orderId'], 'orderIdIndex', 'INDEX'),
            new Index(['refundKey'], 'refundKeyIndex', 'INDEX'),
            new Index(['dateCreated'], 'dateCreatedIndex', 'INDEX'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'inbound_pending_refund';
    }
}
