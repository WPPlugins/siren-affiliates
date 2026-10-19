<?php

namespace Siren\OAuth\Core\Datastores\OAuthRefreshToken\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\OAuth\Core\Models\OAuthRefreshToken;

/**
 * Refresh tokens. Queryable by column, so a site's tokens in one org can be
 * found and revoked when the site disconnects.
 */
interface OAuthRefreshTokenDatastore extends Datastore, DatastoreHasPrimaryKey, DatastoreHasWhere
{
    public function findByTokenHash(string $tokenHash): OAuthRefreshToken;
}
