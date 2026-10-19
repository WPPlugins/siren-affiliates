<?php

namespace Siren\Properties\Service\Datastores\ProgramProperty;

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
 * Which properties a program is eligible to run on. Tenant-scoped (orgId).
 * UNIQUE (orgId, programId, propertyId) makes eligibility idempotent.
 *
 * Implements {@see PropertyReferenceTable}: its `propertyId` is an eligibility
 * reference, not an origin stamp, so it opts out of property origin-scoping
 * (org scoping still applies).
 */
class ProgramPropertiesTable extends Table implements PropertyReferenceTable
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
        return 'program_properties';
    }

    public function getAlias(): string
    {
        return 'pgmprop';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('programId', 'INT', [11], 'NOT NULL'),
            new Column('propertyId', 'INT', [11], 'NOT NULL'),
            (new DateCreatedFactory())->toColumn(),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['programId'], 'programIndex', 'INDEX'),
            new Index(['propertyId'], 'propertyIndex', 'INDEX'),
            new Index($this->tenantColumns->scopeIndex(['programId', 'propertyId']), 'uniqueEligibility', 'UNIQUE'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'programProperty';
    }
}
