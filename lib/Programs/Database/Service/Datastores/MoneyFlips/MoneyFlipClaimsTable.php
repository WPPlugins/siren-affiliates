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
 * The money flip claims, per org: one row per collaborator whose flip to
 * "pays money" was claimed ({@see \Siren\Programs\Core\Interfaces\MoneyFlipClaims}).
 * The unique key on the collaborator is what lets only one of two
 * simultaneous writes claim her flip.
 *
 * Packet pkt/money-flips installs it with the Programs tables and adds it to
 * the integration harness's tables.
 */
class MoneyFlipClaimsTable extends Table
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
        return 'moneyFlipClaims';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'moneyFlipClaim';
    }

    public function getAlias(): string
    {
        return 'mfc';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('collaboratorId', 'BIGINT', null, 'NOT NULL'),
            new Column('causeType', 'VARCHAR', [16], 'NOT NULL'),
            new Column('causeId', 'BIGINT', null, 'NOT NULL'),
            new Column('claimedAt', 'DATETIME', null, 'NOT NULL'),
            new Column('raisedAt', 'DATETIME', null, 'NULL DEFAULT NULL'),
            new Column('attempts', 'INT', [11], 'NOT NULL DEFAULT 0'),
            new Column('nextAttemptAt', 'DATETIME', null, 'NULL DEFAULT NULL'),
            new Column('deadAt', 'DATETIME', null, 'NULL DEFAULT NULL'),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index($this->tenantColumns->scopeIndex(['collaboratorId']), 'uniqueCollaborator', 'UNIQUE'),
            new Index($this->tenantColumns->scopeIndex(['raisedAt', 'deadAt', 'claimedAt']), 'unraised', 'INDEX'),
        ]);
    }
}
