<?php

namespace Siren\Reporting\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;

/**
 * Datastore interface for querying collaborator standing/percentile data.
 *
 * Provides access to pre-computed percentile rankings based on earnings.
 */
interface CollaboratorStandingDatastore extends Datastore
{
}
