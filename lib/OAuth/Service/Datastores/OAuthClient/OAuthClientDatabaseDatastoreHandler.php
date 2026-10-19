<?php

namespace Siren\OAuth\Service\Datastores\OAuthClient;

use Siren\Vendor\PHPNomad\Database\Abstracts\IdentifiableDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\OAuth\Core\Datastores\OAuthClient\Interfaces\OAuthClientDatastoreHandler;
use Siren\OAuth\Core\Models\Adapters\OAuthClientAdapter;
use Siren\OAuth\Core\Models\OAuthClient;

class OAuthClientDatabaseDatastoreHandler extends IdentifiableDatabaseDatastoreHandler implements OAuthClientDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider $serviceProvider,
        OAuthClientsTable       $table,
        OAuthClientAdapter      $adapter,
        TableSchemaService      $tableSchemaService
    ) {
        $this->serviceProvider = $serviceProvider;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = OAuthClient::class;
    }

    /** @inheritDoc */
    public function findByClientId(string $clientId): OAuthClient
    {
        $results = $this->andWhere([
            ['column' => 'clientId', 'operator' => '=', 'value' => $clientId],
        ], 1);

        $model = $results[0] ?? null;
        if (!$model instanceof OAuthClient) {
            throw new RecordNotFoundException('No client found for that client id.');
        }

        return $model;
    }

    /** @inheritDoc */
    public function getActiveClients(): array
    {
        $results = $this->andWhere([
            ['column' => 'status', 'operator' => '=', 'value' => 'active'],
        ]);

        return array_values(array_filter($results, static fn ($model) => $model instanceof OAuthClient));
    }
}
