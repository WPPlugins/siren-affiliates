<?php

namespace Siren\Products\Database\Service\Datastores\ProductOwner;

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

/**
 * The owners of Siren products, one row for each product and collaborator
 * ({@see \Siren\Products\Core\Models\ProductOwner}).
 *
 * A collaborator owns a product once, by the owner key. The index on the
 * collaborator serves the collaborator page and the portal.
 */
class ProductOwnersTable extends Table
{
    use HasTenantColumns;

    /** The unique index on the product and the collaborator. */
    public const OWNER_KEY_INDEX = 'ownerKey';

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
        return 'productOwners';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'productOwner';
    }

    public function getAlias(): string
    {
        return 'productowner';
    }

    public function getTableVersion(): string
    {
        return '1';
    }

    /**
     * @return Column[]
     */
    public function getColumns(): array
    {
        return $this->mergeTenantColumns([
            (new PrimaryKeyFactory())->toColumn(),
            new Column('productId', 'BIGINT', null, 'NOT NULL'),
            new Column('collaboratorId', 'BIGINT', null, 'NOT NULL'),
            (new DateCreatedFactory())->toColumn(),
        ]);
    }

    /**
     * @return Index[]
     */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index($this->tenantColumns->scopeIndex(['productId', 'collaboratorId']), self::OWNER_KEY_INDEX, 'UNIQUE'),
            new Index(['collaboratorId'], 'collaboratorIndex', 'INDEX'),
        ]);
    }
}
