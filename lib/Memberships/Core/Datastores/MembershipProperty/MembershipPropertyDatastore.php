<?php

namespace Siren\Memberships\Core\Datastores\MembershipProperty;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Memberships\Core\Datastores\MembershipProperty\Interfaces\MembershipPropertyDatastore as MembershipPropertyDatastoreInterface;
use Siren\Memberships\Core\Datastores\MembershipProperty\Interfaces\MembershipPropertyDatastoreHandler;

class MembershipPropertyDatastore implements MembershipPropertyDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(MembershipPropertyDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }
}
