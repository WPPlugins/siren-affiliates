<?php

namespace Siren\Inbound\Core\Datastores\InboundPendingAlias\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Stores the aliases of orders that arrived before the orders themselves.
 *
 * @see \Siren\Inbound\Core\Models\InboundPendingAlias
 */
interface InboundPendingAliasDatastore extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey
{
}
