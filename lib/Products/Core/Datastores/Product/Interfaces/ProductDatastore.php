<?php

namespace Siren\Products\Core\Datastores\Product\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Siren products.
 */
interface ProductDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
}
