<?php

namespace Siren\Memberships\Service\Datastores\MembershipProperty;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Memberships\Core\Datastores\MembershipProperty\Interfaces\MembershipPropertyDatastoreHandler;
use Siren\Memberships\Core\Models\Adapters\MembershipPropertyAdapter;
use Siren\Memberships\Core\Models\MembershipProperty;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

/**
 * Tenant-scoped: grants are always read/written within the current org.
 */
class MembershipPropertyDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements MembershipPropertyDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider      $serviceProvider,
        MembershipPropertiesTable    $table,
        MembershipPropertyAdapter    $adapter,
        TableSchemaService           $tableSchemaService,
        TenantScopingStrategy        $tenantScoping
    ) {
        $this->tableSchemaService = $tableSchemaService;
        $this->model = MembershipProperty::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
        $this->tenantScoping = $tenantScoping;
    }
}
