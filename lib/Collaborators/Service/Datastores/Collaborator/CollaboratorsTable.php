<?php

namespace Siren\Collaborators\Service\Datastores\Collaborator;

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
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;

class CollaboratorsTable extends Table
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
        return 'collaborators';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'collab';
    }

    /** @inheritDoc */
    public function getTableVersion(): string
    {
        return '3';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('status', 'VARCHAR', [255], 'NOT NULL'),
            new Column('fullName', 'VARCHAR', [255], 'NOT NULL'),
            new Column('nickname', 'VARCHAR', [255], 'NOT NULL'),
            new Column('email', 'VARCHAR', [255], 'NOT NULL'),
            (new DateCreatedFactory())->toColumn(),
            (new DateModifiedFactory())->toColumn()
        ]);
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['email'], 'emailIndex', 'INDEX'),
            new Index($this->tenantColumns->scopeIndex(['email']), null, 'UNIQUE')
        ]);
    }

    /** @inheritDoc */
    public function getSingularUnprefixedName(): string
    {
        return 'collaborator';
    }
}
