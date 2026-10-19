<?php

namespace Siren\Inbound\Service\Datastores\InboundTestDelivery;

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
 * Deliveries received on test-mode inbound connections.
 *
 * Tenant-scoped, and kept apart from every money table on purpose: no
 * transaction, conversion, obligation, payout, report, or usage meter reads
 * it. {@see \Siren\Inbound\Service\Services\InboundTestModeService} keeps
 * only the newest rows per source.
 */
class InboundTestDeliveriesTable extends Table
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

    /** @inheritDoc */
    public function getUnprefixedName(): string
    {
        return 'inbound_test_deliveries';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'ite';
    }

    /** @inheritDoc */
    public function getTableVersion(): string
    {
        return '1';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('sourceSlug', 'VARCHAR', [64], 'NOT NULL'),
            new Column('outcome', 'VARCHAR', [32], 'NOT NULL'),
            new Column('eventId', 'VARCHAR', [255]),
            new Column('eventType', 'VARCHAR', [255]),
            new Column('note', 'TEXT'),
            new Column('amount', 'BIGINT'),
            new Column('currency', 'VARCHAR', [16]),
            new Column('externalId', 'VARCHAR', [255]),
            new Column('customerId', 'VARCHAR', [255]),
            new Column('opportunityId', 'BIGINT'),
            new Column('credits', 'LONGTEXT'),
            (new DateCreatedFactory())->toColumn(),
        ]);
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['sourceSlug', 'id'], 'sourceSlugIdIndex', 'INDEX'),
        ]);
    }

    /** @inheritDoc */
    public function getSingularUnprefixedName(): string
    {
        return 'inbound_test_delivery';
    }
}
