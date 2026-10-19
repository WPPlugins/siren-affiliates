<?php

namespace Siren\OAuth\Core\Datastores\OAuthRefreshToken\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;

interface OAuthRefreshTokenDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey
{
    /**
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException When no token matches this hash.
     */
    public function findByTokenHash(string $tokenHash): \Siren\OAuth\Core\Models\OAuthRefreshToken;
}
