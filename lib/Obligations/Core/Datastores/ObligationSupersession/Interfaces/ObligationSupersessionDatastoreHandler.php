<?php

namespace Siren\Obligations\Core\Datastores\ObligationSupersession\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Where obligation supersessions are stored: the database on Siren Cloud
 * and on a WordPress edition, and nowhere on a site that reads its records
 * from Siren Cloud.
 */
interface ObligationSupersessionDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
}
