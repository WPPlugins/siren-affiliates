<?php

namespace Siren\Programs\Database\Service\Datastores\MoneyFlips;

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
 * The open money flip sweeps, per org
 * ({@see \Siren\Programs\Core\Interfaces\MoneyFlipSweeps}). A closed sweep's
 * row is deleted. The cursor column is `cursorId`, because `cursor` is a
 * reserved word in MySQL.
 *
 * Packet pkt/money-flips installs it with the Programs tables and adds it to
 * the integration harness's tables.
 */
class MoneyFlipSweepsTable extends Table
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
        return 'moneyFlipSweeps';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'moneyFlipSweep';
    }

    public function getAlias(): string
    {
        return 'mfs';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('kind', 'VARCHAR', [8], 'NOT NULL'),
            new Column('sourceType', 'VARCHAR', [16], 'NOT NULL'),
            new Column('sourceId', 'BIGINT', null, 'NOT NULL'),
            new Column('sourceGroupId', 'BIGINT', null, 'NULL DEFAULT NULL'),
            new Column('causeType', 'VARCHAR', [16], 'NOT NULL'),
            new Column('causeId', 'BIGINT', null, 'NOT NULL'),
            new Column('cursorId', 'BIGINT', null, 'NOT NULL DEFAULT 0'),
            // An ADD sweep's collaborator ids and what they were added to, as JSON.
            new Column('payload', 'LONGTEXT', null, 'NULL'),
            new Column('openedAt', 'DATETIME', null, 'NOT NULL'),
            new Column('attempts', 'INT', [11], 'NOT NULL DEFAULT 0'),
            new Column('nextAttemptAt', 'DATETIME', null, 'NULL DEFAULT NULL'),
            new Column('deadAt', 'DATETIME', null, 'NULL DEFAULT NULL'),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index($this->tenantColumns->scopeIndex(['deadAt', 'openedAt']), 'openOldestFirst', 'INDEX'),
        ]);
    }
}
