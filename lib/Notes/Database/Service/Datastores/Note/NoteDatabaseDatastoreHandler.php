<?php

namespace Siren\Notes\Database\Service\Datastores\Note;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastoreHandler;
use Siren\Notes\Core\Models\Adapters\NoteAdapter;
use Siren\Notes\Core\Models\Note;

class NoteDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements NoteDatastoreHandler
{

    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        NotesTable $table,
        NoteAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    )
    {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = Note::class;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->serviceProvider = $serviceProvider;
    }

    /** @inheritDoc */
    public function idsWhere(array $conditions): array
    {
        $this->initiateQuery(null, null, null, 'ASC', ['id'])->buildConditions($this->scopedConditions($conditions));

        try {
            $rows = $this->serviceProvider->queryStrategy->query($this->serviceProvider->queryBuilder);
        } catch (RecordNotFoundException) {
            return [];
        }

        return array_values(array_map(static fn(array $row): int => (int) $row['id'], $rows));
    }

    /** @inheritDoc */
    public function notesWithIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $this->initiateQuery(null, null, null, 'ASC', ['*'])
            ->buildConditions($this->scopedConditions([['column' => 'id', 'operator' => 'IN', 'value' => $ids]]));

        try {
            /** @var list<Note> $notes */
            $notes = $this->hydrateItems($this->serviceProvider->queryStrategy->query($this->serviceProvider->queryBuilder));
        } catch (RecordNotFoundException) {
            return [];
        }

        return $notes;
    }
}
