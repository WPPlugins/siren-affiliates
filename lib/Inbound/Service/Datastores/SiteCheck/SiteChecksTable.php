<?php

namespace Siren\Inbound\Service\Datastores\SiteCheck;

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
 * One-time check codes and what each one saw, scoped per org.
 *
 * Nothing about a shopper is kept: the page origin the browser named, the
 * route the visit came through and the test opportunity it opened. Codes
 * are made by an admin and expire within minutes, so the table stays small.
 *
 * @see \Siren\Inbound\Core\Models\SiteCheck
 */
class SiteChecksTable extends Table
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
        return 'site_checks';
    }

    public function getAlias(): string
    {
        return 'sck';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('code', 'VARCHAR', [64], 'NOT NULL'),
            new Column('propertyId', 'INT', [11], 'NULL DEFAULT NULL'),
            new Column('integration', 'VARCHAR', [32], 'NULL DEFAULT NULL'),
            new Column('createdAt', 'BIGINT', null, 'NOT NULL'),
            new Column('expiresAt', 'BIGINT', null, 'NOT NULL'),
            new Column('uses', 'INT', [11], 'NOT NULL DEFAULT 0'),
            new Column('seenAt', 'BIGINT', null, 'NULL DEFAULT NULL'),
            new Column('seenVia', 'VARCHAR', [16], 'NULL DEFAULT NULL'),
            new Column('seenSource', 'VARCHAR', [64], 'NULL DEFAULT NULL'),
            new Column('seenOrigin', 'VARCHAR', [255], 'NULL DEFAULT NULL'),
            new Column('opportunityId', 'BIGINT', null, 'NULL DEFAULT NULL'),
            new Column('seenPropertyId', 'INT', [11], 'NULL DEFAULT NULL'),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index($this->tenantColumns->scopeIndex(['code']), 'uniqueCode', 'UNIQUE'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'site_check';
    }
}
