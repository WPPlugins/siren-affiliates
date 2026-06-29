<?php

namespace Siren\Reporting\Core\Datastores\CollaboratorStanding;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Reporting\Core\Datastores\CollaboratorStanding\Interfaces\CollaboratorStandingDatastoreHandler;
use Siren\Reporting\Core\Interfaces\CollaboratorStandingDatastore as CollaboratorStandingDatastoreInterface;

/**
 * Concrete datastore implementation for collaborator standings.
 *
 * @see CollaboratorStandingDatastoreHandler
 */
class CollaboratorStandingDatastore implements CollaboratorStandingDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(CollaboratorStandingDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }
}
