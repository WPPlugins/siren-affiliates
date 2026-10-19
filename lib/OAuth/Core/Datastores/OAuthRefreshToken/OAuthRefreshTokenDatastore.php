<?php

namespace Siren\OAuth\Core\Datastores\OAuthRefreshToken;

use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\OAuth\Core\Datastores\OAuthRefreshToken\Interfaces\OAuthRefreshTokenDatastore as OAuthRefreshTokenDatastoreInterface;
use Siren\OAuth\Core\Datastores\OAuthRefreshToken\Interfaces\OAuthRefreshTokenDatastoreHandler;
use Siren\OAuth\Core\Models\OAuthRefreshToken;

class OAuthRefreshTokenDatastore implements OAuthRefreshTokenDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;
    use WithDatastoreWhereDecorator;

    protected OAuthRefreshTokenDatastoreHandler $handler;

    public function __construct(OAuthRefreshTokenDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
        $this->handler = $datastoreHandler;
    }

    /** @inheritDoc */
    public function findByTokenHash(string $tokenHash): OAuthRefreshToken
    {
        return $this->handler->findByTokenHash($tokenHash);
    }
}
