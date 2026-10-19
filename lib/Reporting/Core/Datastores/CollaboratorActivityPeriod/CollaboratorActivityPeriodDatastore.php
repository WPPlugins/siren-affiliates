<?php

namespace Siren\Reporting\Core\Datastores\CollaboratorActivityPeriod;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Reporting\Core\Datastores\CollaboratorActivityPeriod\Interfaces\CollaboratorActivityPeriodDatastoreHandler;
use Siren\Reporting\Core\Interfaces\CollaboratorActivityPeriodDatastore as CollaboratorActivityPeriodDatastoreInterface;

/**
 * Concrete datastore implementation for collaborator activity periods.
 *
 * @see CollaboratorActivityPeriodDatastoreHandler
 */
class CollaboratorActivityPeriodDatastore implements CollaboratorActivityPeriodDatastoreInterface
{
    use \Siren\Core\Support\WithAtomicIncrementDecorator;
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(CollaboratorActivityPeriodDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }
}
