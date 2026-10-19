<?php

namespace Siren\Notes\Database\Service\Datastores\NoteSource;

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

}