<?php

namespace Siren\Reporting\Core\Datastores\ConnectionHealth\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Handler interface for the connection health records.
 */
interface ConnectionHealthDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey
{
}
