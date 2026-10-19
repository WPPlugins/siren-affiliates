<?php

namespace Siren\OAuth\Core\Datastores\OAuthAuthorizationCode;

use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\OAuth\Core\Datastores\OAuthAuthorizationCode\Interfaces\OAuthAuthorizationCodeDatastore as OAuthAuthorizationCodeDatastoreInterface;
use Siren\OAuth\Core\Datastores\OAuthAuthorizationCode\Interfaces\OAuthAuthorizationCodeDatastoreHandler;
use Siren\OAuth\Core\Models\OAuthAuthorizationCode;

class OAuthAuthorizationCodeDatastore implements OAuthAuthorizationCodeDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected OAuthAuthorizationCodeDatastoreHandler $handler;

    public function __construct(OAuthAuthorizationCodeDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
        $this->handler = $datastoreHandler;
    }

    /** @inheritDoc */
    public function findByCodeHash(string $codeHash): OAuthAuthorizationCode
    {
        return $this->handler->findByCodeHash($codeHash);
    }
}
