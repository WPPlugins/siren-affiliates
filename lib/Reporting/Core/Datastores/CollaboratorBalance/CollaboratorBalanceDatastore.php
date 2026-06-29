<?php

namespace Siren\Reporting\Core\Datastores\CollaboratorBalance;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Reporting\Core\Datastores\CollaboratorBalance\Interfaces\CollaboratorBalanceDatastoreHandler;
use Siren\Reporting\Core\Interfaces\CollaboratorBalanceDatastore as CollaboratorBalanceDatastoreInterface;

/**
 * Concrete datastore implementation for collaborator balances.
 *
 * @see CollaboratorBalanceDatastoreHandler
 */
class CollaboratorBalanceDatastore implements CollaboratorBalanceDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(CollaboratorBalanceDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }
}
