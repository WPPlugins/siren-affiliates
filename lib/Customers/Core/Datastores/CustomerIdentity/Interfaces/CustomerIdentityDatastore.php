<?php

namespace Siren\Customers\Core\Datastores\CustomerIdentity\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Siren's customer identity records.
 *
 * @see \Siren\Customers\Core\Models\CustomerIdentity
 */
interface CustomerIdentityDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
}
