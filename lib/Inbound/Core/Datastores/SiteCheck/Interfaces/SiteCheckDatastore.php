<?php

namespace Siren\Inbound\Core\Datastores\SiteCheck\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Stores one-time check codes and what each one saw.
 *
 * @see \Siren\Inbound\Core\Models\SiteCheck
 */
interface SiteCheckDatastore extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey
{
}
