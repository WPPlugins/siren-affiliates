<?php

namespace Siren\Collaborators\Database\Service\Datastores\CollaboratorsPrograms;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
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
use Siren\Core\Interfaces\DeleteWhereInStrategy;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Organizations\Service\Traits\ValidatesScopedIds;

class CollaboratorsProgramsDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements CollaboratorsProgramsDatastoreHandler
{
    use ValidatesScopedIds;

    protected CollaboratorDatastore $collaborators;
    protected ProgramDatastore $programs;
    protected LoggerStrategy $logger;

    public function __construct(
        DatabaseServiceProvider      $serviceProvider,
        CollaboratorsProgramsTable   $table,
        CollaboratorsProgramsAdapter $adapter,
        TableSchemaService           $tableSchemaService,
        LoggerStrategy               $loggerStrategy,
        TenantScopingStrategy        $tenantScoping,
        protected DeleteWhereInStrategy $deleteWhereIn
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

        $this->insertBindings($programId, ...$collaboratorIds);
    }

    /**
     * Writes a binding for each collaborator not yet bound to the program.
     *
     * A collaborator already bound is skipped, so saving the same list twice,
     * or two saves of one list that overlap in time, bind each pair once
     * and neither fails. The bound pairs are read once for the whole set,
     * where create() reads the table before every row, and reads only the ids,
     * where loading a model for each took a query a row. Each row is then
     * written as create() writes it: scoped to the tenant, cached, and
     * announced with RecordCreated. A pair another save writes between that
     * read and the insert is skipped too.
     *
     * @throws DatastoreErrorException
     */
    protected function insertBindings(int $programId, int ...$collaboratorIds): void
    {
        $collaboratorIds = array_values(array_unique($collaboratorIds));

        if ($collaboratorIds === []) {
            return;
        }

        $bound = array_fill_keys($this->boundCollaboratorIds($programId, $collaboratorIds), true);

        foreach ($collaboratorIds as $collaboratorId) {
            if (isset($bound[$collaboratorId])) {
                continue;
            }

            $attributes = $this->applyPhpDefaults($this->datedAttributes($this->deriveAttributes($this->tenantScoping->decorateAttributes([
                'collaboratorId' => $collaboratorId,
                'programId' => $programId,
            ], $this->table))));

            try {
                $ids = $this->serviceProvider->queryStrategy->insert($this->table, $attributes);
            } catch (DuplicateEntryException $e) {
                continue;
            }

            $model = $this->modelAdapter->toModel(array_merge($attributes, $ids));

            $this->cacheItems([$model]);
            $this->serviceProvider->eventStrategy->broadcast(new RecordCreated($model));
        }
    }

    /**
     * @inheritDoc
     *
     * One read finds which of the pairs exist and one DELETE removes them, so
     * the queries do not grow with the number removed. The rows are then
     * dropped from the cache and announced with RecordDeleted, one each, in
     * the process and without another query, as deleteWhere() does.
     */
    public function unbindManyCollaboratorIds(int $programId, int ...$collaboratorIds): void
    {
        $collaboratorIds = array_values(array_unique($collaboratorIds));

        if ($collaboratorIds === []) {
            return;
        }

        $bound = $this->boundCollaboratorIds($programId, $collaboratorIds);

        if ($bound === []) {
            return;
        }

        $this->deleteWhereIn->deleteWhereIn(
            $this->table->getName(),
            $this->tenantScoping->decorateCompoundKey(['programId' => $programId], $this->table),
            'collaboratorId',
            $bound
        );

        foreach ($bound as $collaboratorId) {
            $identity = ['collaboratorId' => $collaboratorId, 'programId' => $programId];

            $this->serviceProvider->cacheableService->delete($this->getCacheContextForItem($identity));
            $this->serviceProvider->eventStrategy->broadcast(new RecordDeleted(CollaboratorsPrograms::class, $identity));
        }
    }

    /**
     * @inheritDoc
     */
    public function collaboratorIdsOfProgram(int $programId): array
    {
        return $this->boundCollaboratorIds($programId);
    }

    /**
     * The ids of the program's collaborators, in this tenant, from one query
     * that selects the collaborator column and loads no model.
     *
     * @param list<int>|null $only Look only at these collaborators.
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function boundCollaboratorIds(int $programId, ?array $only = null): array
    {
        $conditions = [['column' => 'programId', 'operator' => '=', 'value' => $programId]];

        if ($only !== null) {
            $conditions[] = ['column' => 'collaboratorId', 'operator' => 'IN', 'value' => $only];
        }

        try {
            $this->initiateQuery(null, null, null, 'ASC', ['collaboratorId'])
                ->buildConditions($this->scopedConditions([['type' => 'AND', 'clauses' => $conditions]]));
            $rows = $this->serviceProvider->queryStrategy->query($this->serviceProvider->queryBuilder);
        } catch (RecordNotFoundException $e) {
            return [];
        }

        return array_values(array_map(static fn($row): int => (int) ((array) $row)['collaboratorId'], $rows));
    }
}
