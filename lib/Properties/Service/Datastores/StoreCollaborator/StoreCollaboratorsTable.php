<?php

namespace Siren\Properties\Service\Datastores\StoreCollaborator;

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
 * Which collaborators belong to which connected store. Tenant scoped (orgId).
 * UNIQUE (orgId, collaboratorId, propertyId) makes an association one row.
 * UNIQUE (orgId, propertyId, mergeInto) lets a store hold at most one record
 * for each collaborator, so two requests at once for the same person can't
 * make two. Rows that wait for no one leave mergeInto NULL, which the index
 * doesn't constrain.
 *
 * Implements {@see PropertyReferenceTable}: its `propertyId` names the store
 * the collaborator belongs to, not where the row came from, so it opts out of
 * property origin-scoping (org scoping still applies).
 */
class StoreCollaboratorsTable extends Table implements PropertyReferenceTable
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
        return 'store_collaborators';
    }

    public function getAlias(): string
    {
        return 'storecollab';
    }

    public function getTableVersion(): string
    {
        return '5';
    }

    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('collaboratorId', 'BIGINT', null, 'NOT NULL'),
            new Column('propertyId', 'BIGINT', null, 'NOT NULL'),
            new Column('source', 'VARCHAR', [20], 'NOT NULL'),
            new Column('mergeInto', 'BIGINT', null, 'NULL'),
            new Column('email', 'VARCHAR', [255], 'NULL'),
            // When Siren last asked the person to confirm a held record that
            // a sign-up brought. NULL until it has, and for other rows.
            new Column('confirmationSentAt', 'DATETIME', null, 'NULL'),
            // When Siren last emailed the person that the store moved to
            // Siren Cloud, for a record the store's migration brought. NULL
            // until it has, and for other rows.
            new Column('moveEmailSentAt', 'DATETIME', null, 'NULL'),
            // When Siren next owes the person word of the move, for a record
            // the store's migration created. It waits for the store to switch
            // over, and moves on after each try. NULL when nothing is owed,
            // which is every row from before this column.
            new Column('moveEmailDueAt', 'DATETIME', null, 'NULL'),
            (new DateCreatedFactory())->toColumn(),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['propertyId'], 'propertyIndex', 'INDEX'),
            new Index($this->tenantColumns->scopeIndex(['collaboratorId', 'propertyId']), 'uniqueStoreCollaborator', 'UNIQUE'),
            new Index($this->tenantColumns->scopeIndex(['propertyId', 'mergeInto']), 'uniqueHeldRecord', 'UNIQUE'),
        ]);
    }

    public function getSingularUnprefixedName(): string
    {
        return 'storeCollaborator';
    }
}
