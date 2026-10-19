<?php

namespace Siren\Properties\Core\Datastores\StoreCollaborator;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Properties\Core\Datastores\StoreCollaborator\Interfaces\StoreCollaboratorDatastore as StoreCollaboratorDatastoreInterface;
use Siren\Properties\Core\Datastores\StoreCollaborator\Interfaces\StoreCollaboratorDatastoreHandler;

class StoreCollaboratorDatastore implements StoreCollaboratorDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(StoreCollaboratorDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }
}
