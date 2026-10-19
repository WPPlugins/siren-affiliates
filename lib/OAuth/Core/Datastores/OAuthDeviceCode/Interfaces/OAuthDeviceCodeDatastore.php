<?php

namespace Siren\OAuth\Core\Datastores\OAuthDeviceCode\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\OAuth\Core\Models\OAuthDeviceCode;

interface OAuthDeviceCodeDatastore extends Datastore, DatastoreHasPrimaryKey
{
    public function findByDeviceCodeHash(string $hash): OAuthDeviceCode;
    public function findByUserCode(string $userCode): OAuthDeviceCode;
}
