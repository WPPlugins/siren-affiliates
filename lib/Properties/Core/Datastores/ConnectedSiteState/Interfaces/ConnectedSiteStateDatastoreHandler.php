<?php

namespace Siren\Properties\Core\Datastores\ConnectedSiteState\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

interface ConnectedSiteStateDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey
{
}
