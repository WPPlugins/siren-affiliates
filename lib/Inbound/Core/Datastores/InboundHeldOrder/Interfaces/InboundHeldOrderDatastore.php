<?php

namespace Siren\Inbound\Core\Datastores\InboundHeldOrder\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Stores paid orders held for a late order claim.
 *
 * @see \Siren\Inbound\Core\Models\InboundHeldOrder
 */
interface InboundHeldOrderDatastore extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey
{
}
