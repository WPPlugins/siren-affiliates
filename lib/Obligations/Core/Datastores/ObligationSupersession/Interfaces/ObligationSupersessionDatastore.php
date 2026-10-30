<?php

namespace Siren\Obligations\Core\Datastores\ObligationSupersession\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Stores which obligation replaced which, when a sale changed after its
 * rewards were made.
 *
 * @see \Siren\Obligations\Core\Models\ObligationSupersession
 */
interface ObligationSupersessionDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
}
