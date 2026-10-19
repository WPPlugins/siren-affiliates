<?php

namespace Siren\OAuth\Core;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\OAuth\Core\Datastores\OAuthClient\OAuthClientDatastore;
use Siren\OAuth\Core\Datastores\OAuthClient\Interfaces\OAuthClientDatastore as OAuthClientDatastoreInterface;
use Siren\OAuth\Core\Datastores\OAuthAuthorizationCode\OAuthAuthorizationCodeDatastore;
use Siren\OAuth\Core\Datastores\OAuthAuthorizationCode\Interfaces\OAuthAuthorizationCodeDatastore as OAuthAuthorizationCodeDatastoreInterface;
use Siren\OAuth\Core\Datastores\OAuthRefreshToken\OAuthRefreshTokenDatastore;
use Siren\OAuth\Core\Datastores\OAuthRefreshToken\Interfaces\OAuthRefreshTokenDatastore as OAuthRefreshTokenDatastoreInterface;
use Siren\OAuth\Core\Datastores\OAuthDeviceCode\OAuthDeviceCodeDatastore;
use Siren\OAuth\Core\Datastores\OAuthDeviceCode\Interfaces\OAuthDeviceCodeDatastore as OAuthDeviceCodeDatastoreInterface;
use Siren\OAuth\Core\Services\OAuthJwtService;
use Siren\OAuth\Core\Services\OAuthService;

class Initializer implements HasClassDefinitions
{
    public function getClassDefinitions(): array
    {
        return [
            OAuthClientDatastore::class => OAuthClientDatastoreInterface::class,
            OAuthAuthorizationCodeDatastore::class => OAuthAuthorizationCodeDatastoreInterface::class,
            OAuthRefreshTokenDatastore::class => OAuthRefreshTokenDatastoreInterface::class,
            OAuthDeviceCodeDatastore::class => OAuthDeviceCodeDatastoreInterface::class,
            \Siren\OAuth\Core\Datastores\OAuthClientRevocation\OAuthClientRevocationDatastore::class => \Siren\OAuth\Core\Datastores\OAuthClientRevocation\Interfaces\OAuthClientRevocationDatastore::class,
            // OAuthJwtService and OAuthService carry env-derived scalars
            // (secret, issuer, device URI) — the platform factory-binds them.
            \Siren\OAuth\Core\Services\ScopeService::class => \Siren\OAuth\Core\Services\ScopeService::class,
        ];
    }
}
