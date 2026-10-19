<?php

namespace Siren\OAuth\Service\Datastores\OAuthDeviceCode;

use Siren\Vendor\PHPNomad\Database\Abstracts\IdentifiableDatabaseDatastoreHandler;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Database\Providers\DatabaseServiceProvider;
use Siren\Vendor\PHPNomad\Database\Services\TableSchemaService;
use Siren\OAuth\Core\Datastores\OAuthDeviceCode\Interfaces\OAuthDeviceCodeDatastoreHandler;
use Siren\OAuth\Core\Models\Adapters\OAuthDeviceCodeAdapter;
use Siren\OAuth\Core\Models\OAuthDeviceCode;

class OAuthDeviceCodeDatabaseDatastoreHandler extends IdentifiableDatabaseDatastoreHandler implements OAuthDeviceCodeDatastoreHandler
{
    public function __construct(
        DatabaseServiceProvider   $serviceProvider,
        OAuthDeviceCodesTable     $table,
        OAuthDeviceCodeAdapter    $adapter,
        TableSchemaService        $tableSchemaService
    ) {
        $this->serviceProvider = $serviceProvider;
        $this->table = $table;
        $this->modelAdapter = $adapter;
        $this->tableSchemaService = $tableSchemaService;
        $this->model = OAuthDeviceCode::class;
    }

    /** @inheritDoc */
    public function findByDeviceCodeHash(string $hash): OAuthDeviceCode
    {
        $results = $this->andWhere([
            ['column' => 'deviceCodeHash', 'operator' => '=', 'value' => $hash],
        ], 1);

        $model = $results[0] ?? null;
        if (!$model instanceof OAuthDeviceCode) {
            throw new RecordNotFoundException('No device code found for that hash.');
        }

        return $model;
    }

    /** @inheritDoc */
    public function findByUserCode(string $userCode): OAuthDeviceCode
    {
        $results = $this->andWhere([
            ['column' => 'userCode', 'operator' => '=', 'value' => strtoupper($userCode)],
            ['column' => 'status', 'operator' => '=', 'value' => 'pending'],
        ], 1);

        $model = $results[0] ?? null;
        if (!$model instanceof OAuthDeviceCode) {
            throw new RecordNotFoundException('No pending device code found for that user code.');
        }

        return $model;
    }
}
