<?php

namespace Siren\Utilities\Service\Datastores\Moment;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Utilities\Core\Datastores\Moment\Interfaces\MomentDatastoreHandler;
use Siren\Utilities\Core\Models\Adapters\MomentAdapter;
use Siren\Utilities\Core\Models\Moment;

class MomentDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements MomentDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        MomentsTable $table,
        MomentAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Moment::class;
        /** @phpstan-ignore assign.propertyType (MomentsTable implements Interfaces\Table; framework property-covariance false-positive, the same one LocksTable carries) */
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}
