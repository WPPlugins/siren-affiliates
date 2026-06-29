<?php

namespace Siren\Distributions\Service\Datastores\CollaboratorsDistributors;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Interfaces\Table;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Distributions\Core\Datastores\CollaboratorsDistributors\Interfaces\CollaboratorsDistributorsDatastoreHandler;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore;
use Siren\Distributions\Core\Models\Adapters\CollaboratorsDistributorsAdapter;
use Siren\Distributions\Core\Models\CollaboratorsDistributors;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

class CollaboratorsDistributorsDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements CollaboratorsDistributorsDatastoreHandler
{
    protected CollaboratorDatastore $collaborators;
    protected DistributorDatastore $distributors;
    protected LoggerStrategy $logger;

    public function __construct(
        DatabaseServiceProvider          $serviceProvider,
        CollaboratorsDistributorsTable   $table,
        CollaboratorsDistributorsAdapter $adapter,
        TableSchemaService               $tableSchemaService,
        LoggerStrategy                   $loggerStrategy,
        TenantScopingStrategy            $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->logger = $loggerStrategy;
        $this->model = CollaboratorsDistributors::class;
        $this->table = $table;
        $this->tableSchemaService = $tableSchemaService;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /**
     * @param Table $table
     * @param ...$ids
     * @return void
     * @throws RecordNotFoundException
     */
    protected function validateIds(Table $table, ...$ids): bool
    {
        $queryBuilder = (clone $this->serviceProvider->queryBuilder)->reset()->from($table);
        $clauseBuilder = (clone $this->serviceProvider->clauseBuilder)->reset()->useTable($table);
        try {
            $queryBuilder->select('id')->where($clauseBuilder->andWhere('id', 'IN', ...$ids));

            return count($ids) === count($this->serviceProvider->queryStrategy->query($queryBuilder));
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            throw new RecordNotFoundException('Could not validate IDs');
        }
    }

    /**
     * @inheritDoc
     */
    public function bind(int $collaboratorId, int $distributorId): void
    {
        if (
            !$this->validateIds($this->table->getLeftTable(), $collaboratorId) ||
            !$this->validateIds($this->table->getRightTable(), $distributorId)
        ) {
            throw new RecordNotFoundException("Binding of distributors failed because the distributor ID does not exist");
        }

        $this->create([
            'collaboratorId' => $collaboratorId,
            'distributorId' => $distributorId
        ]);
    }

    /**
     * @inheritDoc
     */
    public function bindManyDistributorIds(int $collaboratorId, int ...$distributorIds): void
    {
        if (
            !$this->validateIds($this->table->getLeftTable(), $collaboratorId) ||
            !$this->validateIds($this->table->getRightTable(), ...$distributorIds)
        ) {
            throw new RecordNotFoundException("Binding of distributors failed because some of the distributor IDs do not exist");
        }

        foreach ($distributorIds as $distributorId) {
            $this->create([
                'collaboratorId' => $collaboratorId,
                'distributorId' => $distributorId
            ]);
        }
    }

    /**
     * @inheritDoc
     */
    public function bindManyCollaboratorIds(int $distributorId, int ...$collaboratorIds): void
    {
        if (
            !$this->validateIds($this->table->getLeftTable(), ...$collaboratorIds) ||
            !$this->validateIds($this->table->getRightTable(), $distributorId)
        ) {
            throw new RecordNotFoundException("Binding of distributors failed because some of the collaborator IDs do not exist");
        }

        foreach ($collaboratorIds as $collaboratorId) {
            $this->create([
                'collaboratorId' => $collaboratorId,
                'distributorId' => $distributorId
            ]);
        }
    }
}
