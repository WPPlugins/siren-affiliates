<?php

namespace Siren\OAuth\Core\Datastores\OAuthClient;

use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\OAuth\Core\Datastores\OAuthClient\Interfaces\OAuthClientDatastore as OAuthClientDatastoreInterface;
use Siren\OAuth\Core\Datastores\OAuthClient\Interfaces\OAuthClientDatastoreHandler;
use Siren\OAuth\Core\Models\OAuthClient;

class OAuthClientDatastore implements OAuthClientDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected OAuthClientDatastoreHandler $handler;

    public function __construct(OAuthClientDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
        $this->handler = $datastoreHandler;
    }

    /** @inheritDoc */
    public function findByClientId(string $clientId): OAuthClient
    {
        return $this->handler->findByClientId($clientId);
    }

    /** @inheritDoc */
    public function getActiveClients(): array
    {
        return $this->handler->getActiveClients();
    }
}
