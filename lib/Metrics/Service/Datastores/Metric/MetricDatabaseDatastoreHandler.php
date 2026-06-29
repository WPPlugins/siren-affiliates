<?php

namespace Siren\Metrics\Service\Datastores\Metric;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Metrics\Core\Datastores\Metric\Interfaces\MetricDatastoreHandler;
use Siren\Metrics\Core\Models\Adapters\MetricAdapter;
use Siren\Metrics\Core\Models\Metric;

class MetricDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements MetricDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        MetricsTable $table,
        MetricAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Metric::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }
}