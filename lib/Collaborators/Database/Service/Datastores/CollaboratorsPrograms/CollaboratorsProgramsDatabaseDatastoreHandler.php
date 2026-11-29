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
use Siren\Core\Support\DuplicateKeyError;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Organizations\Service\Traits\ValidatesScopedIds;

class CollaboratorsProgramsDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements CollaboratorsProgramsDatastoreHandler
{
    use ValidatesScopedIds;

    /** Rows per multi-row insert, as InsertIgnoringDuplicatesStrategy chunks them. */
    private const INSERT_CHUNK = 500;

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
        protected DeleteWhereInStrategy $deleteWhereIn,
        protected \Siren\Core\Interfaces\InsertIgnoringDuplicatesStrategy $insertIgnoringDuplicates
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
    public function bindManyCollaboratorIds(int $programId, int ...$collaboratorIds): int
    {
        if (
            !$this->validateIds($this->table->getLeftTable(), ...$collaboratorIds) ||
            !$this->validateIds($this->table->getRightTable(), $programId)
        ) {
            throw new RecordNotFoundException("Binding of programs failed because some of the collaborator IDs do not exist");
        }

        return $this->insertBindings($programId, ...$collaboratorIds);
    }

    /**
     * Writes a binding for each collaborator not yet bound to the program.
     *
     * The bound pairs are read once for the whole set, and a collaborator
     * already bound is skipped, so saving the same list twice binds each pair
     * once and neither save fails. The rest go in one multi-row insert per
     * 500 through InsertIgnoringDuplicatesStrategy, so a pair another save
     * writes between the read and the insert is skipped too. Only when a
     * multi-row insert fails are that statement's rows written one insert a
     * row, skipping a duplicate, so a failure partway leaves every row before
     * it written and names the one that failed. Each row is written as
     * create() writes it: scoped to the tenant, cached, and announced with
     * RecordCreated.
     *
     * A multi-row insert that reports it wrote no row wrote none of its
     * chunk: another write put every pair there between the read and the
     * insert. That chunk is not announced and counts nothing. One that wrote
     * any row counts its whole chunk, since the insert does not say which.
     *
     * @return int The rows written.
     * @throws DatastoreErrorException
     */
    protected function insertBindings(int $programId, int ...$collaboratorIds): int
    {
        $collaboratorIds = array_values(array_unique($collaboratorIds));

        if ($collaboratorIds === []) {
            return 0;
        }

        $bound = array_fill_keys($this->boundCollaboratorIds($programId, $collaboratorIds), true);
        $rows = [];

        foreach ($collaboratorIds as $collaboratorId) {
            if (isset($bound[$collaboratorId])) {
                continue;
            }

            $rows[] = $this->applyPhpDefaults($this->datedAttributes($this->deriveAttributes($this->tenantScoping->decorateAttributes([
                'collaboratorId' => $collaboratorId,
                'programId' => $programId,
            ], $this->table))));
        }

        $count = 0;
        foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
            try {
                $written = $this->insertIgnoringDuplicates->insertIgnoringDuplicates($this->table->getName(), $chunk) === 0 ? [] : $chunk;
            } catch (DatastoreErrorException $e) {
                $written = $this->insertEachRow($chunk);
            }

            $this->announceCreated($written);
            $count += count($written);
        }

        return $count;
    }

    /**
     * Writes rows one insert each, after a multi-row insert of them failed.
     * A row already there is skipped. The first other failure propagates,
     * after the rows before it were written and announced.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>> The rows this call wrote.
     * @throws DatastoreErrorException
     */
    protected function insertEachRow(array $rows): array
    {
        $written = [];

        foreach ($rows as $row) {
            try {
                $written[] = array_merge($row, $this->serviceProvider->queryStrategy->insert($this->table, $row));
            } catch (DuplicateEntryException $e) {
                continue;
            } catch (DatastoreErrorException $e) {
                if (DuplicateKeyError::matches($e)) {
                    continue;
                }

                $this->announceCreated($written);

                throw $e;
            }
        }

        return $written;
    }

    /**
     * Caches each written row's model and raises RecordCreated for it, as
     * create() does, with no further query.
     *
     * @param list<array<string, mixed>> $rows
     */
    protected function announceCreated(array $rows): void
    {
        foreach ($rows as $row) {
            $model = $this->modelAdapter->toModel($row);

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
     * The same scoped read as {@see boundCollaboratorIds()} over these
     * collaborators. A failed query throws, as every read of this handler
     * does.
     */
    public function collaboratorIdsInProgramForWrite(int $programId, array $collaboratorIds): array
    {
        $collaboratorIds = array_values(array_unique(array_map('intval', $collaboratorIds)));

        if ($collaboratorIds === []) {
            return [];
        }

        $found = array_flip($this->boundCollaboratorIds($programId, $collaboratorIds));

        return array_values(array_filter($collaboratorIds, static fn(int $id): bool => isset($found[$id])));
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
            // No row matched, so there is nothing to read.
            return [];
        }

        return array_values(array_map(static fn($row): int => (int) ((array) $row)['collaboratorId'], $rows));
    }
}
