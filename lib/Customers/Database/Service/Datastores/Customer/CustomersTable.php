<?php

namespace Siren\Customers\Database\Service\Datastores\Customer;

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

/**
 * Siren's customers, one row for each ({@see \Siren\Customers\Core\Models\Customer}).
 *
 * A row holds no personal data of its own. Its identities, opportunities,
 * collaborator links and sales sit in their own tables.
 */
class CustomersTable extends Table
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
        return 'customers';
    }

    public function getSingularUnprefixedName(): string
    {
        return 'customer';
    }

    public function getAlias(): string
    {
        return 'cust';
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
            new Column('mergedIntoId', 'BIGINT', null, 'DEFAULT NULL'),
            new Column('lastSeenAt', 'DATETIME', null, 'DEFAULT NULL'),
            (new DateCreatedFactory())->toColumn(),
            (new DateModifiedFactory())->toColumn(),
        ]);
    }

    /**
     * @return Index[]
     */
    public function getIndices(): array
    {
        return $this->mergeTenantIndices([
            new Index(['mergedIntoId'], 'mergedIntoIndex', 'INDEX'),
            new Index($this->tenantColumns->scopeIndex(['lastSeenAt']), 'lastSeenIndex', 'INDEX'),
        ]);
    }
}
