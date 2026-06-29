<?php

namespace Siren\Configs\Core\Datastores\Config\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

interface ConfigDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasCounts
{
}