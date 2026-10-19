<?php

namespace Siren\EngineActivity\Core\Datastores\EngineActivityPeriod\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Handler interface for engine-activity period datastore operations.
 */
interface EngineActivityPeriodDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasPrimaryKey, \Siren\Core\Interfaces\CanIncrementAtomically
{
}
