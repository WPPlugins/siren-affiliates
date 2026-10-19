<?php

namespace Siren\OAuth\Core\Datastores\OAuthClientRevocation\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

interface OAuthClientRevocationDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey
{
}
