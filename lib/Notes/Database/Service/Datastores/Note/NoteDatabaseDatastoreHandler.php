<?php

namespace Siren\Notes\Database\Service\Datastores\Note;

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
}