<?php

namespace Siren\Memberships\Service\Datastores\MembershipProperty;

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
 * Which properties a membership may access. Tenant-scoped (orgId) so the grant
 * set is itself org-isolated. UNIQUE (orgId, membershipId, propertyId) makes
 * grants idempotent and the "who has X and Y but not Z" query a clean GROUP BY.
 *
 * Implements {@see PropertyReferenceTable}: its `propertyId` is the grant target,
 * not an origin stamp, so it opts out of property read/write scoping (org scoping
 * still applies).
 */
class MembershipPropertiesTable extends Table implements PropertyReferenceTable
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
        return 'membership_properties';
    }

    public function getAlias(): string
    {
        return 'mbrprop';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('membershipId', 'INT', [11], 'NOT NULL'),
            new Column('propertyId', 'INT', [11], 'NOT NULL'),
            (new DateCreatedFactory())->toColumn(),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['membershipId'], 'membershipIndex', 'INDEX'),
            new Index(['propertyId'], 'propertyIndex', 'INDEX'),
            new Index($this->tenantColumns->scopeIndex(['membershipId', 'propertyId']), 'uniqueGrant', 'UNIQUE'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'membershipProperty';
    }
}
