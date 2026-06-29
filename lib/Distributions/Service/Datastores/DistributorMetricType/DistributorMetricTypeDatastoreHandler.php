<?php

namespace Siren\Distributions\Service\Datastores\DistributorMetricType;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Distributions\Core\Datastores\DistributorMetricTypes\Interfaces\DistributorMetricTypeDatastoreHandler as DistributorMetricTypeDatastoreHandlerInterface;
use Siren\Distributions\Core\Models\Adapters\DistributorMetricTypeAdapter;
use Siren\Distributions\Core\Models\DistributorMetricType;

class DistributorMetricTypeDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements DistributorMetricTypeDatastoreHandlerInterface
{

    public function __construct(
        DatabaseServiceProvider      $serviceProvider,
        DistributorMetricTypesTable  $table,
        DistributorMetricTypeAdapter $adapter,
        TableSchemaService           $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->model = DistributorMetricType::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
        $this->tableSchemaService = $tableSchemaService;
    }

    /**
     * @inheritDoc
     */
    public function getMetricTypeForDistributor(int $distributorId, string $metricType): DistributorMetricType
    {
        $results = $this->andWhere([
            ['column' => 'distributorId', 'operator' => '=', 'value' => $distributorId],
            ['column' => 'metricType', 'operator' => '=', 'value' => $metricType]
        ]);

        if (empty($results)) {
            throw new RecordNotFoundException('This distributor does not have the specified metric type');
        }

        return $results[0];
    }

    /**
     * @inheritDoc
     */
    public function getDistributorMetricTypes(int $distributorId): array
    {
        return $this->andWhere([['column' => 'distributorId', 'operator' => '=', 'value' => $distributorId]]);
    }
}
