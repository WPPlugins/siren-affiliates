<?php

namespace Siren\Reporting\Core\Datastores\CollaboratorEarningsPeriod\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;

/**
 * Handler interface for collaborator earnings period datastore operations.
 */
interface CollaboratorEarningsPeriodDatastoreHandler extends Datastore, \Siren\Core\Interfaces\CanIncrementAtomically
{
}
