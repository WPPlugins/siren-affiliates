<?php

namespace Siren\Customers\Database\Service\Datastores\CustomerCollaborator;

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
 * The lifetime links between customers and collaborators, one row for each
 * ({@see \Siren\Customers\Core\Models\CustomerCollaborator}). A pair is
 * linked once, which the link key holds.
 */
class CustomerCollaboratorsTable extends Table
{
    use HasTenantColumns;

    /** The unique index that keeps one row for each customerIdand collaboratorId. */
    public const LINK_KEY_INDEX = 'linkKey';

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
        return 'customerCollaborators';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'customerCollaborator';
    }

    public function getAlias(): string
    {
        return 'custcollab';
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
            new Column('customerId', 'BIGINT', null, 'NOT NULL'),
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
            new Index($this->tenantColumns->scopeIndex(['customerId', 'collaboratorId']), self::LINK_KEY_INDEX, 'UNIQUE'),
            new Index(['collaboratorId'], 'collaboratorIndex', 'INDEX'),
        ]);
    }
}
