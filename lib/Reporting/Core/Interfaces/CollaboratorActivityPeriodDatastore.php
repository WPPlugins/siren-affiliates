<?php

namespace Siren\Reporting\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Datastore interface for querying collaborator activity period aggregates.
 *
 * Provides access to pre-aggregated activity counts grouped by collaborator,
 * activity type, and time period (day or month).
 */
interface CollaboratorActivityPeriodDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, \Siren\Core\Interfaces\CanIncrementAtomically
{
}
