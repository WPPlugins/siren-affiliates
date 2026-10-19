<?php

namespace Siren\Collaborators\Database\Service\Datastores\Collaborator;

use Siren\Collaborators\Core\Models\Collaborator;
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
    /*
     * Lengths of the text columns that API fields are stored in. The column
     * definitions below and the request validations both read them, so the
     * limit the API enforces cannot drift from the column.
     */
    public const FULL_NAME_LENGTH = Collaborator::FULL_NAME_LENGTH;
    public const NICKNAME_LENGTH = Collaborator::NICKNAME_LENGTH;
    public const EMAIL_LENGTH = Collaborator::EMAIL_LENGTH;
    public const STATUS_LENGTH = Collaborator::STATUS_LENGTH;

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
            new Column('status', 'VARCHAR', [self::STATUS_LENGTH], 'NOT NULL'),
            new Column('fullName', 'VARCHAR', [self::FULL_NAME_LENGTH], 'NOT NULL'),
            new Column('nickname', 'VARCHAR', [self::NICKNAME_LENGTH], 'NOT NULL'),
            new Column('email', 'VARCHAR', [self::EMAIL_LENGTH], 'NOT NULL'),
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
