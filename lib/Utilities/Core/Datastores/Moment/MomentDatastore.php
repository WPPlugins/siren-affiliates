<?php

namespace Siren\Utilities\Core\Datastores\Moment;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Utilities\Core\Datastores\Moment\Interfaces\MomentDatastore as MomentDatastoreInterface;
use Siren\Utilities\Core\Datastores\Moment\Interfaces\MomentDatastoreHandler;

class MomentDatastore implements MomentDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(
        MomentDatastoreHandler $datastoreHandler
    ) {
        $this->datastoreHandler = $datastoreHandler;
    }
}
