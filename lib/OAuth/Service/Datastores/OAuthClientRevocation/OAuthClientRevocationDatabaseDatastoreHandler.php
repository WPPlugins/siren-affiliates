<?php

namespace Siren\OAuth\Service\Datastores\OAuthClientRevocation;

use Siren\Vendor\PHPNomad\Database\Abstracts\IdentifiableDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\OAuth\Core\Datastores\OAuthClientRevocation\Interfaces\OAuthClientRevocationDatastoreHandler;
use Siren\OAuth\Core\Models\Adapters\OAuthClientRevocationAdapter;
use Siren\OAuth\Core\Models\OAuthClientRevocation;

class OAuthClientRevocationDatabaseDatastoreHandler extends IdentifiableDatabaseDatastoreHandler implements OAuthClientRevocationDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        OAuthClientRevocationsTable $table,
        OAuthClientRevocationAdapter $adapter,
        TableSchemaService $tableSchemaService
    ) {
        $this->serviceProvider = $serviceProvider;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = OAuthClientRevocation::class;
    }
}
