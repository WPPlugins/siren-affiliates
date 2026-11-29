<?php

namespace Siren\Reporting\Database\Service\Datastores\ConnectionHealth;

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
 * What the last check of each idle connection found, one row per idle
 * connection. A connection with recent activity has no row.
 *
 * The Property column names the store the connection belongs to, so a
 * member kept to some stores reads only theirs. The store's name is kept as
 * it was at the check, for the dashboard to show without reading it again.
 *
 * Broken Since is when the connection's current break was first found, as a
 * Unix time. It is set once per break, by a conditional update that only the
 * first scan to find the break wins, and cleared when a probe finds the
 * connection ok. An unknown finding leaves it as it was.
 */
class ConnectionHealthTable extends Table
{
    use HasTenantColumns;

    public function __construct(
        HasLocalDatabasePrefix $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider $charsetProvider,
        HasCollateProvider $collateProvider,
        TableSchemaService $tableSchemaService,
        TenantColumnProvider $tenantColumns
    ) {
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService);
        $this->tenantColumns = $tenantColumns;
    }

    public function getUnprefixedName(): string
    {
        return 'connection_checks';
    }

    public function getAlias(): string
    {
        return 'conh';
    }

    public function getTableVersion(): string
    {
        return '2';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('kind', 'VARCHAR', [16], 'NOT NULL'),
            new Column('connectionKey', 'VARCHAR', [191], 'NOT NULL'),
            new Column('propertyId', 'INT', [11], 'NULL DEFAULT NULL'),
            new Column('propertyName', 'VARCHAR', [255], "NOT NULL DEFAULT ''"),
            new Column('source', 'VARCHAR', [64], 'NOT NULL'),
            new Column('name', 'VARCHAR', [191], 'NOT NULL'),
            new Column('status', 'VARCHAR', [16], 'NOT NULL'),
            new Column('reason', 'VARCHAR', [255], 'NULL DEFAULT NULL'),
            new Column('lastActivityAt', 'DATETIME', null, 'NULL DEFAULT NULL'),
            new Column('checkedAt', 'DATETIME', null, 'NOT NULL'),
            new Column('brokenSince', 'INT', [11], 'NULL DEFAULT NULL'),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index($this->tenantColumns->scopeIndex(['kind', 'connectionKey']), 'uniqueConnection', 'UNIQUE'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'connection_check';
    }
}
