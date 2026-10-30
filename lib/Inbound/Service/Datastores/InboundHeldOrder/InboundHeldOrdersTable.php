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
use Siren\Properties\Core\Interfaces\PropertyReferenceTable;

/**
 * Paid orders held for a late order claim, scoped per org.
 *
 * Rows live for at most {@see \Siren\Inbound\Service\Services\StorefrontAttributionService::HOLD_HOURS}
 * hours. A claim that matches turns the row into a sale and deletes it.
 *
 * Implements {@see PropertyReferenceTable}: `propertyId` names the Property
 * whose connection the order arrived on, and is written by the code that holds
 * the order, not stamped from the request.
 *
 * @see \Siren\Inbound\Core\Models\InboundHeldOrder
 */
class InboundHeldOrdersTable extends Table implements PropertyReferenceTable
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
        return '4';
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
            // The coupon codes the order used, as JSON, raised with the sale
            // when a claim or the expiry sweep records it. Rows held before
            // version 3 have none.
            new Column('couponCodes', 'TEXT'),
            // The Property whose connection the order arrived on. Rows held
            // before version 4 have none.
            new Column('propertyId', 'INT', [11], 'NULL DEFAULT NULL'),
            (new DateCreatedFactory())->toColumn(),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['sourceSlug', 'externalId'], 'sourceSlugExternalIdIndex', 'INDEX'),
            new Index(['propertyId'], 'propertyIndex', 'INDEX'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'inbound_held_order';
    }
}
