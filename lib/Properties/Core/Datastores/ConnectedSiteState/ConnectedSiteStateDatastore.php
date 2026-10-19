<?php

namespace Siren\Properties\Core\Datastores\ConnectedSiteState;

use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Properties\Core\Datastores\ConnectedSiteState\Interfaces\ConnectedSiteStateDatastore as ConnectedSiteStateDatastoreInterface;
use Siren\Properties\Core\Datastores\ConnectedSiteState\Interfaces\ConnectedSiteStateDatastoreHandler;

class ConnectedSiteStateDatastore implements ConnectedSiteStateDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastorePrimaryKeyDecorator;

    public function __construct(ConnectedSiteStateDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }
}
