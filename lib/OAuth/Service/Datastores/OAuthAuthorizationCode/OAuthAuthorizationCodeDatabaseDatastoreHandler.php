<?php

namespace Siren\OAuth\Service\Datastores\OAuthAuthorizationCode;

use Siren\Vendor\PHPNomad\Database\Abstracts\IdentifiableDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\OAuth\Core\Datastores\OAuthAuthorizationCode\Interfaces\OAuthAuthorizationCodeDatastoreHandler;
use Siren\OAuth\Core\Models\Adapters\OAuthAuthorizationCodeAdapter;
use Siren\OAuth\Core\Models\OAuthAuthorizationCode;

class OAuthAuthorizationCodeDatabaseDatastoreHandler extends IdentifiableDatabaseDatastoreHandler implements OAuthAuthorizationCodeDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider         $serviceProvider,
        OAuthAuthorizationCodesTable    $table,
        OAuthAuthorizationCodeAdapter   $adapter,
        TableSchemaService              $tableSchemaService
    ) {
        $this->serviceProvider = $serviceProvider;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = OAuthAuthorizationCode::class;
    }

    /** @inheritDoc */
    public function findByCodeHash(string $codeHash): OAuthAuthorizationCode
    {
        $results = $this->andWhere([
            ['column' => 'codeHash', 'operator' => '=', 'value' => $codeHash],
        ], 1);

        $model = $results[0] ?? null;
        if (!$model instanceof OAuthAuthorizationCode) {
            throw new RecordNotFoundException('No authorization code found for that hash.');
        }

        return $model;
    }
}
