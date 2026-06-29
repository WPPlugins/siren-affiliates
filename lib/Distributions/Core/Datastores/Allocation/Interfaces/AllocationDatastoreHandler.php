<?php

namespace Siren\Distributions\Core\Datastores\Allocation\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

interface AllocationDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasCounts
{
}