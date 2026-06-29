<?php

namespace Siren\Reporting\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;

/**
 * Datastore interface for querying collaborator balance aggregates.
 *
 * Provides access to pre-aggregated balance data grouped by collaborator,
 * currency, and status.
 */
interface CollaboratorBalanceDatastore extends Datastore
{
}
