<?php

namespace Siren\Users\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Users\Core\Datastores\User\Interfaces\UserDatastore as UserDatastoreInterface;
use Siren\Users\Core\Datastores\User\Interfaces\UserDatastoreHandler;
use Siren\Users\Core\Datastores\User\UserDatastore;
use Siren\Users\Core\Interfaces\PasswordHasher as PasswordHasherInterface;
use Siren\Users\Service\Datastores\User\UserDatabaseDatastoreHandler;
use Siren\Users\Service\Rest\GetCurrentUser;
use Siren\Users\Service\Rest\ListMemberships;
use Siren\Users\Service\Rest\Login;
use Siren\Users\Service\Rest\RefreshToken;
use Siren\Users\Service\Rest\Register;
use Siren\Users\Service\Rest\SelectOrg;
use Siren\Users\Service\Rest\Logout;
use Siren\Users\Service\Rest\SwitchOrg;
use Siren\Users\Service\Services\PasswordHasher;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasControllers
{
    use HasSettableContainer;

    public function getClassDefinitions(): array
    {
        return [
            UserDatabaseDatastoreHandler::class => UserDatastoreHandler::class,
            UserDatastore::class => UserDatastoreInterface::class,
            PasswordHasher::class => PasswordHasherInterface::class,
        ];
    }

    public function getControllers(): array
    {
        return [
            Login::class,
            Register::class,
            RefreshToken::class,
            GetCurrentUser::class,
            SelectOrg::class,
            ListMemberships::class,
            SwitchOrg::class,
            Logout::class,
        ];
    }
}
