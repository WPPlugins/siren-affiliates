<?php

namespace Siren\OAuth\Core\Datastores\OAuthDeviceCode;

use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\OAuth\Core\Datastores\OAuthDeviceCode\Interfaces\OAuthDeviceCodeDatastore as OAuthDeviceCodeDatastoreInterface;
use Siren\OAuth\Core\Datastores\OAuthDeviceCode\Interfaces\OAuthDeviceCodeDatastoreHandler;
use Siren\OAuth\Core\Models\OAuthDeviceCode;

class OAuthDeviceCodeDatastore implements OAuthDeviceCodeDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected OAuthDeviceCodeDatastoreHandler $handler;

    public function __construct(OAuthDeviceCodeDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
        $this->handler = $datastoreHandler;
    }

    public function findByDeviceCodeHash(string $hash): OAuthDeviceCode
    {
        return $this->handler->findByDeviceCodeHash($hash);
    }

    public function findByUserCode(string $userCode): OAuthDeviceCode
    {
        return $this->handler->findByUserCode($userCode);
    }
}
