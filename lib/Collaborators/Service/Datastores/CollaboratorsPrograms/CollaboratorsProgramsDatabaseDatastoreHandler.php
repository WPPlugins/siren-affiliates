<?php

namespace Siren\Collaborators\Service\Datastores\CollaboratorsPrograms;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Interfaces\Table;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorsPrograms\Interfaces\CollaboratorsProgramsDatastoreHandler;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Collaborators\Core\Models\Adapters\CollaboratorsProgramsAdapter;
use Siren\Collaborators\Core\Models\CollaboratorsPrograms;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

class CollaboratorsProgramsDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements CollaboratorsProgramsDatastoreHandler
{
    protected CollaboratorDatastore $collaborators;
    protected ProgramDatastore $programs;
    protected LoggerStrategy $logger;

    public function __construct(
        DatabaseServiceProvider      $serviceProvider,
        CollaboratorsProgramsTable   $table,
        CollaboratorsProgramsAdapter $adapter,
        TableSchemaService           $tableSchemaService,
        LoggerStrategy               $loggerStrategy,
        TenantScopingStrategy        $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->logger = $loggerStrategy;
        $this->model = CollaboratorsPrograms::class;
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
    public function bind(int $collaboratorId, int $programId): void
    {
        if (
            !$this->validateIds($this->table->getLeftTable(), $collaboratorId) ||
            !$this->validateIds($this->table->getRightTable(), $programId)
        ) {
            throw new RecordNotFoundException("Binding of programs failed because the program ID does not exist");
        }

        $this->create([
            'collaboratorId' => $collaboratorId,
            'programId' => $programId
        ]);
    }

    /**
     * @inheritDoc
     */
    public function bindManyProgramIds(int $collaboratorId, int ...$programIds): void
    {
        if (
            !$this->validateIds($this->table->getLeftTable(), $collaboratorId) ||
            !$this->validateIds($this->table->getRightTable(), ...$programIds)
        ) {
            throw new RecordNotFoundException("Binding of programs failed because some of the program IDs do not exist");
        }

        foreach ($programIds as $programId) {
            $this->create([
                'collaboratorId' => $collaboratorId,
                'programId' => $programId
            ]);
        }
    }

    /**
     * @inheritDoc
     */
    public function bindManyCollaboratorIds(int $programId, int ...$collaboratorIds): void
    {
        if (
            !$this->validateIds($this->table->getLeftTable(), ...$collaboratorIds) ||
            !$this->validateIds($this->table->getRightTable(), $programId)
        ) {
            throw new RecordNotFoundException("Binding of programs failed because some of the collaborator IDs do not exist");
        }

        foreach ($collaboratorIds as $collaboratorId) {
            $this->create([
                'collaboratorId' => $collaboratorId,
                'programId' => $programId
            ]);
        }
    }
}