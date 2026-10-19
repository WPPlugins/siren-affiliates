<?php

namespace Siren\OAuth\Service;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\OAuth\Service\Datastores\OAuthClient\OAuthClientDatabaseDatastoreHandler;
use Siren\OAuth\Core\Datastores\OAuthClient\Interfaces\OAuthClientDatastoreHandler;
use Siren\OAuth\Service\Datastores\OAuthAuthorizationCode\OAuthAuthorizationCodeDatabaseDatastoreHandler;
use Siren\OAuth\Core\Datastores\OAuthAuthorizationCode\Interfaces\OAuthAuthorizationCodeDatastoreHandler;
use Siren\OAuth\Service\Datastores\OAuthRefreshToken\OAuthRefreshTokenDatabaseDatastoreHandler;
use Siren\OAuth\Core\Datastores\OAuthRefreshToken\Interfaces\OAuthRefreshTokenDatastoreHandler;
use Siren\OAuth\Service\Datastores\OAuthDeviceCode\OAuthDeviceCodeDatabaseDatastoreHandler;
use Siren\OAuth\Core\Datastores\OAuthDeviceCode\Interfaces\OAuthDeviceCodeDatastoreHandler;

class Initializer implements HasClassDefinitions
{
    public function getClassDefinitions(): array
    {
        return [
            OAuthClientDatabaseDatastoreHandler::class => OAuthClientDatastoreHandler::class,
            OAuthAuthorizationCodeDatabaseDatastoreHandler::class => OAuthAuthorizationCodeDatastoreHandler::class,
            OAuthRefreshTokenDatabaseDatastoreHandler::class => OAuthRefreshTokenDatastoreHandler::class,
            OAuthDeviceCodeDatabaseDatastoreHandler::class => OAuthDeviceCodeDatastoreHandler::class,
            \Siren\OAuth\Service\Datastores\OAuthClientRevocation\OAuthClientRevocationDatabaseDatastoreHandler::class => \Siren\OAuth\Core\Datastores\OAuthClientRevocation\Interfaces\OAuthClientRevocationDatastoreHandler::class,
        ];
    }
}
