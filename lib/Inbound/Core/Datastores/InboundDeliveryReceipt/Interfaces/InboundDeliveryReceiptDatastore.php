<?php

namespace Siren\Inbound\Core\Datastores\InboundDeliveryReceipt\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Stores what reached each inbound connection, one row per event type.
 *
 * @see \Siren\Inbound\Core\Models\InboundDeliveryReceipt
 */
interface InboundDeliveryReceiptDatastore extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey
{
}
