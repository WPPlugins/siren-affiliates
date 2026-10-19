<?php

namespace Siren\OAuth\Core\Datastores\OAuthAuthorizationCode\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;

interface OAuthAuthorizationCodeDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey
{
    /**
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException When no code matches this hash.
     */
    public function findByCodeHash(string $codeHash): \Siren\OAuth\Core\Models\OAuthAuthorizationCode;
}
