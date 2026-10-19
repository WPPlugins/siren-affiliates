<?php

namespace Siren\Users\Core\Datastores\RevokedSession;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Users\Core\Datastores\RevokedSession\Interfaces\RevokedSessionDatastore as RevokedSessionDatastoreInterface;
use Siren\Users\Core\Datastores\RevokedSession\Interfaces\RevokedSessionDatastoreHandler;

class RevokedSessionDatastore implements RevokedSessionDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(RevokedSessionDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }
}
