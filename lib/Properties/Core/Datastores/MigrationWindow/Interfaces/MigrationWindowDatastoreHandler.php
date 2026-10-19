<?php

namespace Siren\Properties\Core\Datastores\MigrationWindow\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

interface MigrationWindowDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey
{
}
