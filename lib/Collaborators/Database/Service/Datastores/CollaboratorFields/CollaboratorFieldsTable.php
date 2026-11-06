<?php

namespace Siren\Collaborators\Database\Service\Datastores\CollaboratorFields;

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
use Siren\Collaborators\Core\Services\CollaboratorFields;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;

/**
 * The custom fields a merchant keeps about each collaborator, scoped per org.
 *
 * One row per collaborator and key. The columns are `fieldKey` and
 * `fieldValue` because `key` is a reserved word in MySQL. There is no
 * foreign key to the collaborator. Their fields are removed after they are
 * deleted, by {@see \Siren\Collaborators\Service\Listeners\RemoveDeletedCollaboratorFields}.
 *
 * @see \Siren\Collaborators\Core\Models\CollaboratorField
 */
class CollaboratorFieldsTable extends Table
{
    use HasTenantColumns;

    /** Name of the unique index that gives a collaborator each key once. */
    public const FIELD_INDEX = 'collaboratorField';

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
        return 'collaboratorFields';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'collaboratorField';
    }

    public function getAlias(): string
    {
        return 'collabfld';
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
            new Column('fieldKey', 'VARCHAR', [CollaboratorFields::KEY_LENGTH], 'NOT NULL'),
            new Column('fieldValue', 'VARCHAR', [CollaboratorFields::VALUE_LENGTH], 'NOT NULL'),
            (new DateCreatedFactory())->toColumn(),
            (new DateModifiedFactory())->toColumn(),
        ]);
    }

    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            // Each key once per collaborator, within an organization.
            new Index($this->tenantColumns->scopeIndex(['collaboratorId', 'fieldKey']), self::FIELD_INDEX, 'UNIQUE'),
            // The merge tag picker lists the keys in use.
            new Index($this->tenantColumns->scopeIndex(['fieldKey']), 'fieldKeyIndex', 'INDEX'),
        ]);
    }
}
