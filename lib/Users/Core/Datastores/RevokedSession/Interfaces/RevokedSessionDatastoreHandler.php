<?php

namespace Siren\Users\Core\Datastores\RevokedSession\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

interface RevokedSessionDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
}
