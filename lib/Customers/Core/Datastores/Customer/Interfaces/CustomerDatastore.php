<?php

namespace Siren\Customers\Core\Datastores\Customer\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Siren's customer records.
 *
 * @see \Siren\Customers\Core\Models\Customer
 */
interface CustomerDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
}
