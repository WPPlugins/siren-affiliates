<?php

namespace Siren\OAuth\Core\Datastores\OAuthClient\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;

interface OAuthClientDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey
{
    /**
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException When no client carries this id.
     */
    public function findByClientId(string $clientId): \Siren\OAuth\Core\Models\OAuthClient;

    /** @return \Siren\OAuth\Core\Models\OAuthClient[] */
    public function getActiveClients(): array;
}
