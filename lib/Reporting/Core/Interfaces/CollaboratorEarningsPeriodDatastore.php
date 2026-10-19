<?php

namespace Siren\Reporting\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Datastore interface for querying collaborator earnings period aggregates.
 *
 * Provides access to pre-aggregated earnings data grouped by collaborator,
 * currency, and time period (day or month).
 */
interface CollaboratorEarningsPeriodDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, \Siren\Core\Interfaces\CanIncrementAtomically
{
}
