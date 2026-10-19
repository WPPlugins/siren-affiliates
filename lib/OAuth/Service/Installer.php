<?php

namespace Siren\OAuth\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Framework\Traits\CanInstallTables;
use Siren\Vendor\PHPNomad\Loader\Interfaces\Loadable;
use Siren\OAuth\Service\Datastores\OAuthClient\OAuthClientsTable;
use Siren\OAuth\Service\Datastores\OAuthAuthorizationCode\OAuthAuthorizationCodesTable;
use Siren\OAuth\Service\Datastores\OAuthRefreshToken\OAuthRefreshTokensTable;
use Siren\OAuth\Service\Datastores\OAuthDeviceCode\OAuthDeviceCodesTable;

class Installer implements CanSetContainer, Loadable
{
    use HasSettableContainer;
    use CanInstallTables;

    public function load(): void
    {
        $this->createTables();
    }

    protected function getTablesToInstall(): array
    {
        return [
            OAuthClientsTable::class,
            OAuthAuthorizationCodesTable::class,
            OAuthRefreshTokensTable::class,
            OAuthDeviceCodesTable::class,
            \Siren\OAuth\Service\Datastores\OAuthClientRevocation\OAuthClientRevocationsTable::class,
        ];
    }
}
