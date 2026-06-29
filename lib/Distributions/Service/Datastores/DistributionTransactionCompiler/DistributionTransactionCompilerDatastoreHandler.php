<?php

namespace Siren\Distributions\Service\Datastores\DistributionTransactionCompiler;

use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Distributions\Core\Datastores\DistributionTransactionCompilers\Interfaces\DistributionTransactionCompilerDatastoreHandler as DistributionTransactionCompilerDatastoreHandlerInterface;
use Siren\Distributions\Core\Models\Adapters\DistributionTransactionCompilerAdapter;
use Siren\Distributions\Core\Models\DistributionTransactionCompiler;

class DistributionTransactionCompilerDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements DistributionTransactionCompilerDatastoreHandlerInterface
{

    public function __construct(
        DatabaseServiceProvider      $serviceProvider,
        DistributionTransactionCompilersTable  $table,
        DistributionTransactionCompilerAdapter $adapter,
        TableSchemaService           $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->model = DistributionTransactionCompiler::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
        $this->tableSchemaService = $tableSchemaService;
    }

    /**
     * @param int $distributionId
     * @return DistributionTransactionCompiler[]
     * @throws DatastoreErrorException
     */
    public function getDistributionTransactionCompilers(int $distributionId): array
    {
        return $this->andWhere([['column' => 'distributionId', 'operator' => '=', 'value' => $distributionId]]);
    }
}