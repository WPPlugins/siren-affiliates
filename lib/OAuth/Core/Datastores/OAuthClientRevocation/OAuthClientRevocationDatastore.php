<?php

namespace Siren\OAuth\Core\Datastores\OAuthClientRevocation;

use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\OAuth\Core\Datastores\OAuthClientRevocation\Interfaces\OAuthClientRevocationDatastore as OAuthClientRevocationDatastoreInterface;
use Siren\OAuth\Core\Datastores\OAuthClientRevocation\Interfaces\OAuthClientRevocationDatastoreHandler;

class OAuthClientRevocationDatastore implements OAuthClientRevocationDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastorePrimaryKeyDecorator;

    public function __construct(OAuthClientRevocationDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }
}
