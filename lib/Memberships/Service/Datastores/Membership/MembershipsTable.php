<?php

namespace Siren\Memberships\Service\Datastores\Membership;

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
use Siren\Organizations\Core\Interfaces\TenantColumnProvider;
use Siren\Organizations\Service\Traits\HasTenantColumns;

class MembershipsTable extends Table
{
    /*
     * Lengths of the text columns that API fields are stored in. The column
     * definitions below and the request validations both read them, so the
     * limit the API enforces cannot drift from the column.
     */
    public const ROLE_LENGTH = 50;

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

    /** @inheritDoc */
    public function getUnprefixedName(): string
    {
        return 'memberships';
    }

    /** @inheritDoc */
    public function getAlias(): string
    {
        return 'mbr';
    }

    /** @inheritDoc */
    public function getTableVersion(): string
    {
        // v3 briefly carried a JSON `propertyScope` column; per-member property
        // access now lives in the membership_properties junction table instead.
        // v4 drops that column — bumped past v3 so schema-sync reconciles any
        // environment that installed the interim shape.
        return '4';
    }

    /** @inheritDoc */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('userId', 'INT', [11], 'NOT NULL'),
            new Column('role', 'VARCHAR', [self::ROLE_LENGTH], 'NOT NULL'),
            new Column('status', 'VARCHAR', [50], 'NOT NULL'),
            (new DateCreatedFactory())->toColumn(),
            (new DateModifiedFactory())->toColumn(),
        ]);
    }

    /** @inheritDoc */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index($this->tenantColumns->scopeIndex(['userId']), null, 'UNIQUE'),
            new Index(['userId'], 'userIdIndex', 'INDEX'),
        ]);
    }

    /** @inheritDoc */
    public function getSingularUnprefixedName(): string
    {
        return 'membership';
    }
}
