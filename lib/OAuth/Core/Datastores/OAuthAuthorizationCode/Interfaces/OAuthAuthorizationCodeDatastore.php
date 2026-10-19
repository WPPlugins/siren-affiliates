<?php

namespace Siren\OAuth\Core\Datastores\OAuthAuthorizationCode\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\OAuth\Core\Models\OAuthAuthorizationCode;

interface OAuthAuthorizationCodeDatastore extends Datastore, DatastoreHasPrimaryKey
{
    public function findByCodeHash(string $codeHash): OAuthAuthorizationCode;
}
