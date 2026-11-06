<?php

namespace Siren\Mappings\Database\Service\Datastores\Mapping;

use Siren\Vendor\PHPNomad\Database\Abstracts\Table;
use Siren\Vendor\PHPNomad\Database\Factories\Column;
use Siren\Vendor\PHPNomad\Database\Factories\Index;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCharsetProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasCollateProvider;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasGlobalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Interfaces\HasLocalDatabasePrefix;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;
use Siren\Mappings\Core\Models\Mapping;

class MappingsTable extends Table
{
    use HasTenantColumns;

    public function __construct(
        HasLocalDatabasePrefix  $localPrefixProvider,
        HasGlobalDatabasePrefix $globalPrefixProvider,
        HasCharsetProvider      $charsetProvider,
        HasCollateProvider      $collateProvider,
        TableSchemaService      $tableSchemaService,
        TenantColumnProvider    $tenantColumns
    )
    {
        parent::__construct($localPrefixProvider, $globalPrefixProvider, $charsetProvider, $collateProvider, $tableSchemaService);
        $this->tenantColumns = $tenantColumns;
    }

    /** @inheritdoc */
    public function getUnprefixedName(): string
    {
        return 'mappings';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'map';
    }

    public function getTableVersion(): string
    {
        return '5';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            new Column('localId', 'BIGINT', null, 'NOT NULL'),
            new Column('externalId', 'CHAR', [Mapping::EXTERNAL_ID_MAX_LENGTH], 'NOT NULL'),
            new Column('localType', 'VARCHAR', [255], 'NOT NULL'),
            new Column('externalType', 'VARCHAR', [Mapping::EXTERNAL_TYPE_MAX_LENGTH], 'NOT NULL'),
            // Set only on a mapping that must be the single one for its
            // external record (a sale's transaction). NULL everywhere else,
            // and a UNIQUE index skips NULLs, so mappings that may repeat an
            // external id are untouched. See Mapping::uniqueKeyFor().
            new Column('uniqueKey', 'CHAR', [Mapping::UNIQUE_KEY_LENGTH], 'NULL DEFAULT NULL'),
        ]);
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        $identity = ['localId', 'externalId', 'localType', 'externalType'];
        return $this->mergeTenantIndices([
            // One per org on the SaaS, like the unique key below. Without the
            // org, two organizations could not hold the same mapping. A
            // sale's order claim has no record of its own, so its localId is
            // derived from the order, and the same store order number in two
            // orgs made the second org's sale fail on this key.
            new Index($this->tenantColumns->scopeIndex($identity), '', 'PRIMARY KEY'),
            new Index($identity, 'identity_index', 'INDEX'),
            // One per org on the SaaS, where scopeIndex() puts orgId first.
            new Index($this->tenantColumns->scopeIndex(['uniqueKey']), Mapping::UNIQUE_KEY_INDEX, 'UNIQUE'),
            // Finds a mapping from its external record. The primary key leads
            // with localId, so without this each lookup walks all of an org's
            // mappings. externalId comes first because it narrows the most,
            // and externalType before localType because some lookups and
            // deletes give the external id and type alone.
            new Index($this->tenantColumns->scopeIndex(['externalId', 'externalType', 'localType']), Mapping::EXTERNAL_LOOKUP_INDEX, 'INDEX'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'mapping';
    }
}
