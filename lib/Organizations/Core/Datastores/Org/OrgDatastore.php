<?php

namespace Siren\Organizations\Core\Datastores\Org;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastore as BaseOrgDatastore;
use Siren\Organizations\Core\Datastores\Org\Interfaces\OrgDatastoreHandler;
use Siren\Organizations\Core\Models\Org;

class OrgDatastore implements BaseOrgDatastore
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(OrgDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }

    public function getBySlug(string $slug): Org
    {
        /** @var Org $result */
        $result = $this->datastoreHandler->findBy('slug', $slug);
        return $result;
    }

    public function getByApiKey(string $apiKey): Org
    {
        /** @var Org $result */
        $result = $this->datastoreHandler->findBy('apiKey', $apiKey);
        return $result;
    }
}
