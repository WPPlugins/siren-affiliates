<?php

namespace Siren\Properties\Core\Datastores\MigrationWindow\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * When each connected site may migrate its data into Siren Cloud. Not
 * tenant scoped: the org is a column, because a window opens while a grant
 * is exchanged, before any tenant is known.
 */
interface MigrationWindowDatastore extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey
{
}
