<?php

namespace Siren\Notes\Database\Service\Datastores\NoteSource;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Notes\Core\Datastores\NoteSource\Interfaces\NoteSourceDatastoreHandler;
use Siren\Notes\Core\Models\Adapters\NoteSourceAdapter;
use Siren\Notes\Core\Models\NoteSource;


class NoteSourcesDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements NoteSourceDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        NoteSourcesTable $table,
        NoteSourceAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = NoteSource::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /** @inheritDoc */
    public function noteIdsWhere(array $conditions): array
    {
        $this->initiateQuery(null, null, null, 'ASC', ['noteId'])->buildConditions($this->scopedConditions($conditions));
        $this->serviceProvider->queryBuilder->groupBy('noteId');

        try {
            $rows = $this->serviceProvider->queryStrategy->query($this->serviceProvider->queryBuilder);
        } catch (RecordNotFoundException) {
            return [];
        }

        return array_values(array_map(static fn(array $row): int => (int) $row['noteId'], $rows));
    }

    /** @inheritDoc */
    public function sourcesOfNote(int $noteId): array
    {
        $this->initiateQuery(null, null, null, 'ASC', ['*'])
            ->buildConditions($this->scopedConditions([['column' => 'noteId', 'operator' => '=', 'value' => $noteId]]));

        try {
            /** @var list<NoteSource> $sources */
            $sources = $this->hydrateItems($this->serviceProvider->queryStrategy->query($this->serviceProvider->queryBuilder));
        } catch (RecordNotFoundException) {
            return [];
        }

        return $sources;
    }

    /** @inheritDoc */
    public function sourcesOfNotes(array $noteIds): array
    {
        if ($noteIds === []) {
            return [];
        }

        $this->initiateQuery(null, null, 'id', 'ASC', ['*'])
            ->buildConditions($this->scopedConditions([['column' => 'noteId', 'operator' => 'IN', 'value' => $noteIds]]));

        try {
            /** @var list<NoteSource> $sources */
            $sources = $this->hydrateItems($this->serviceProvider->queryStrategy->query($this->serviceProvider->queryBuilder));
        } catch (RecordNotFoundException) {
            return [];
        }

        return $sources;
    }
}
