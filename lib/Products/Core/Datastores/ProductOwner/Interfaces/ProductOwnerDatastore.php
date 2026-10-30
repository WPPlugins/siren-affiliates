<?php

namespace Siren\Products\Core\Datastores\ProductOwner\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * The collaborators who earn from each Siren product.
 */
interface ProductOwnerDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
}
