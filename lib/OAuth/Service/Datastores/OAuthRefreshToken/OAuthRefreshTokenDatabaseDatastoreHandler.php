<?php

namespace Siren\OAuth\Service\Datastores\OAuthRefreshToken;

use Siren\Vendor\PHPNomad\Database\Abstracts\IdentifiableDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\OAuth\Core\Datastores\OAuthRefreshToken\Interfaces\OAuthRefreshTokenDatastoreHandler;
use Siren\OAuth\Core\Models\Adapters\OAuthRefreshTokenAdapter;
use Siren\OAuth\Core\Models\OAuthRefreshToken;

class OAuthRefreshTokenDatabaseDatastoreHandler extends IdentifiableDatabaseDatastoreHandler implements OAuthRefreshTokenDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider    $serviceProvider,
        OAuthRefreshTokensTable    $table,
        OAuthRefreshTokenAdapter   $adapter,
        TableSchemaService         $tableSchemaService
    ) {
        $this->serviceProvider = $serviceProvider;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = OAuthRefreshToken::class;
    }

    /** @inheritDoc */
    public function findByTokenHash(string $tokenHash): OAuthRefreshToken
    {
        $results = $this->andWhere([
            ['column' => 'tokenHash', 'operator' => '=', 'value' => $tokenHash],
        ], 1);

        $model = $results[0] ?? null;
        if (!$model instanceof OAuthRefreshToken) {
            throw new RecordNotFoundException('No refresh token found for that hash.');
        }

        return $model;
    }
}
