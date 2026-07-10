<?php

namespace Siren\Distributions\Service\Datastores\DistributorPostAllocationAction;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Distributions\Core\Datastores\DistributorPostAllocationActions\Interfaces\DistributorPostAllocationActionDatastoreHandler as DistributorPostAllocationActionDatastoreHandlerInterface;
use Siren\Distributions\Core\Models\Adapters\DistributorPostAllocationActionAdapter;
use Siren\Distributions\Core\Models\DistributorPostAllocationAction;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

class DistributorPostAllocationActionDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements DistributorPostAllocationActionDatastoreHandlerInterface
{
    public function __construct(
        DatabaseServiceProvider                     $serviceProvider,
        DistributorPostAllocationActionsTable       $table,
        DistributorPostAllocationActionAdapter      $adapter,
        TableSchemaService                          $tableSchemaService,
        TenantScopingStrategy                       $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->model = DistributorPostAllocationAction::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
        $this->tableSchemaService = $tableSchemaService;
    }

    public function getActionsForDistributor(int $distributorId): array
    {
        return $this->andWhere([
            ['column' => 'distributorId', 'operator' => '=', 'value' => $distributorId],
        ]);
    }
}
