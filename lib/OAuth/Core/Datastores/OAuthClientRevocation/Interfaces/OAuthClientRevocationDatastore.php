<?php

namespace Siren\OAuth\Core\Datastores\OAuthClientRevocation\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * OAuth clients cut off from one organization. Not tenant scoped: the org is
 * a column, because a revocation must be read while authenticating a token,
 * before any tenant is known.
 */
interface OAuthClientRevocationDatastore extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey
{
}
