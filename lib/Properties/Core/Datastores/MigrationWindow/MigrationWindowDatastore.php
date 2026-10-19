<?php

namespace Siren\Properties\Core\Datastores\MigrationWindow;

use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Properties\Core\Datastores\MigrationWindow\Interfaces\MigrationWindowDatastore as MigrationWindowDatastoreInterface;
use Siren\Properties\Core\Datastores\MigrationWindow\Interfaces\MigrationWindowDatastoreHandler;

class MigrationWindowDatastore implements MigrationWindowDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastorePrimaryKeyDecorator;

    public function __construct(MigrationWindowDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }
}
