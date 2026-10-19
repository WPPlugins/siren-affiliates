<?php

namespace Siren\Reporting\Core\Datastores\CollaboratorEarningsPeriod;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Reporting\Core\Datastores\CollaboratorEarningsPeriod\Interfaces\CollaboratorEarningsPeriodDatastoreHandler;
use Siren\Reporting\Core\Interfaces\CollaboratorEarningsPeriodDatastore as CollaboratorEarningsPeriodDatastoreInterface;

/**
 * Concrete datastore implementation for collaborator earnings periods.
 *
 * @see CollaboratorEarningsPeriodDatastoreHandler
 */
class CollaboratorEarningsPeriodDatastore implements CollaboratorEarningsPeriodDatastoreInterface
{
    use \Siren\Core\Support\WithAtomicIncrementDecorator;
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(CollaboratorEarningsPeriodDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }
}
