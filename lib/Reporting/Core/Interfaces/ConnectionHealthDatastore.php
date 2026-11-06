<?php

namespace Siren\Reporting\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * What the daily check last found for each of the organization's connections.
 */
interface ConnectionHealthDatastore extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey
{
}
