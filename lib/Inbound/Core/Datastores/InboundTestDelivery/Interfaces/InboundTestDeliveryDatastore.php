<?php

namespace Siren\Inbound\Core\Datastores\InboundTestDelivery\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Test-mode deliveries, one row each, scoped to the current org.
 *
 * @see \Siren\Inbound\Core\Models\InboundTestDelivery
 * @see \Siren\Inbound\Service\Datastores\InboundTestDelivery\InboundTestDeliveryDatabaseDatastoreHandler
 */
interface InboundTestDeliveryDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
}
