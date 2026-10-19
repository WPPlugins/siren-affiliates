<?php

namespace Siren\Properties\Core\Datastores\ConnectedSiteState\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * What Siren Cloud knows about each connected site's state. Not tenant
 * scoped: the org is a column, because the last event is stamped while a
 * site's token is being authenticated.
 */
interface ConnectedSiteStateDatastore extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey
{
}
