<?php

namespace Siren\OAuth\Core\Datastores\OAuthClient\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\OAuth\Core\Models\OAuthClient;

interface OAuthClientDatastore extends Datastore, DatastoreHasPrimaryKey
{
    public function findByClientId(string $clientId): OAuthClient;

    /** @return \Siren\OAuth\Core\Models\OAuthClient[] */
    public function getActiveClients(): array;
}
