<?php

namespace Siren\Inbound\Service\Datastores\InboundConnectionRecord;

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
use Siren\Configs\Core\Models\Config;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;
use Siren\Properties\Core\Interfaces\PropertyReferenceTable;

/**
 * The connections of a Property to its inbound sources, scoped per org.
 *
 * One row per Property, source and mode. `token` is the random part of the
 * webhook URL and `storefrontKey` the random part of the public visit URL.
 * Both are looked up across every org to find the owner, so each is unique in
 * the whole table, not only within an org. The two secrets are stored sealed
 * (see {@see Config::STORED_VALUE_LENGTH}).
 *
 * Implements {@see PropertyReferenceTable}: `propertyId` names the Property the
 * connection belongs to. It is not the origin of a record, so the Property
 * scope that stamps and filters records leaves it alone. Org scoping applies.
 *
 * @see \Siren\Inbound\Core\Models\InboundConnectionRecord
 */
class InboundConnectionsTable extends Table implements PropertyReferenceTable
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
        return 'inbound_connections';
    }

    public function getAlias(): string
    {
        return 'ibc';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('propertyId', 'INT', [11], 'NOT NULL'),
            new Column('sourceSlug', 'VARCHAR', [64], 'NOT NULL'),
            new Column('mode', 'VARCHAR', [8], "NOT NULL DEFAULT 'live'"),
            new Column('token', 'VARCHAR', [64], 'NOT NULL'),
            new Column('signingSecret', 'VARCHAR', [Config::STORED_VALUE_LENGTH], 'NULL DEFAULT NULL'),
            new Column('storefrontKey', 'VARCHAR', [64], 'NULL DEFAULT NULL'),
            new Column('storefrontSecret', 'VARCHAR', [Config::STORED_VALUE_LENGTH], 'NULL DEFAULT NULL'),
            new Column('storefrontIssuedAt', 'BIGINT', null, 'NULL DEFAULT NULL'),
            (new DateCreatedFactory())->toColumn(),
            (new DateModifiedFactory())->toColumn(),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['propertyId'], 'propertyIndex', 'INDEX'),
            // The webhook URL token and the storefront key name their owner
            // across every org, so each is unique in the whole table. A UNIQUE
            // index lets a NULL storefront key repeat.
            new Index(['token'], 'uniqueToken', 'UNIQUE'),
            new Index(['sourceSlug', 'storefrontKey'], 'uniqueStorefrontKey', 'UNIQUE'),
            new Index($this->tenantColumns->scopeIndex(['propertyId', 'sourceSlug', 'mode']), 'uniqueConnection', 'UNIQUE'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'inboundConnection';
    }
}
