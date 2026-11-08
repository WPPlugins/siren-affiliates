<?php

namespace Siren\Notes\Database\Service\Datastores\NoteVersion;

use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Notes\Core\Datastores\NoteVersion\Interfaces\NoteVersionDatastoreHandler;
use Siren\Notes\Core\Models\Adapters\NoteVersionAdapter;
use Siren\Notes\Core\Models\NoteVersion;
use Siren\Organizations\Core\Interfaces\TenantScopingStrategy;
use Siren\Organizations\Service\Datastores\TenantScopedDatabaseDatastoreHandler;

class NoteVersionsDatabaseDatastoreHandler extends TenantScopedDatabaseDatastoreHandler implements NoteVersionDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        NoteVersionsTable $table,
        NoteVersionAdapter $adapter,
        TableSchemaService $tableSchemaService,
        TenantScopingStrategy $tenantScoping
    ) {
        $this->tenantScoping = $tenantScoping;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = NoteVersion::class;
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
}
