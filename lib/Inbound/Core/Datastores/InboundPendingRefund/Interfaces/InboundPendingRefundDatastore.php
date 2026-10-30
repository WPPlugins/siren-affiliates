<?php

namespace Siren\Inbound\Core\Datastores\InboundPendingRefund\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Stores refunds that arrived before the orders they refund.
 *
 * @see \Siren\Inbound\Core\Models\InboundPendingRefund
 */
interface InboundPendingRefundDatastore extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey
{
}
