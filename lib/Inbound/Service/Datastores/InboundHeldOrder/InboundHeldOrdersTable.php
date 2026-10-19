<?php

namespace Siren\Inbound\Service\Datastores\InboundHeldOrder;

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
 * Paid orders held for a late order claim, scoped per org.
 *
 * Rows live for at most {@see \Siren\Inbound\Service\Services\StorefrontAttributionService::HOLD_HOURS}
 * hours. A claim that matches turns the row into a sale and deletes it.
 *
 * @see \Siren\Inbound\Core\Models\InboundHeldOrder
 */
class InboundHeldOrdersTable extends Table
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
        return 'inbound_held_orders';
    }

    public function getAlias(): string
    {
        return 'iho';
    }

    public function getTableVersion(): string
    {
        return '2';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('sourceSlug', 'VARCHAR', [64], 'NOT NULL'),
            new Column('externalId', 'VARCHAR', [191], 'NOT NULL'),
            new Column('amount', 'BIGINT', null, 'NOT NULL'),
            new Column('currency', 'VARCHAR', [16]),
            new Column('claimAmount', 'BIGINT'),
            new Column('claimCurrency', 'VARCHAR', [16]),
            new Column('customerId', 'VARCHAR', [255]),
            // The typed lines the sale is recorded with, as JSON. Rows held
            // before version 2 have none and are credited as one line.
            new Column('orderLines', 'TEXT'),
            (new DateCreatedFactory())->toColumn(),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['sourceSlug', 'externalId'], 'sourceSlugExternalIdIndex', 'INDEX'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'inbound_held_order';
    }
}
