<?php

namespace Siren\Utilities\Core\Datastores\Lock;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Utilities\Core\Datastores\Lock\Interfaces\LockDatastore as LockDatastoreInterface;
use Siren\Utilities\Core\Datastores\Lock\Interfaces\LockDatastoreHandler;

class LockDatastore implements LockDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(
        LockDatastoreHandler $datastoreHandler
    ) {
        $this->datastoreHandler = $datastoreHandler;
    }
}
