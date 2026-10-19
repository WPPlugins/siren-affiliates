<?php

namespace Siren\Reporting\Core\Datastores\CollaboratorActivityPeriod\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;

/**
 * Handler interface for collaborator activity period datastore operations.
 */
interface CollaboratorActivityPeriodDatastoreHandler extends Datastore, \Siren\Core\Interfaces\CanIncrementAtomically
{
}
