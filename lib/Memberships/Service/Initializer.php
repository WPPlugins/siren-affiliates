<?php

namespace Siren\Memberships\Service;

use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Memberships\Core\Datastores\Membership\Interfaces\MembershipDatastore as MembershipDatastoreInterface;
use Siren\Memberships\Core\Datastores\Membership\Interfaces\MembershipDatastoreHandler;
use Siren\Memberships\Core\Datastores\Membership\MembershipDatastore;
use Siren\Memberships\Service\Datastores\Membership\MembershipDatabaseDatastoreHandler;

final class Initializer implements CanSetContainer, HasClassDefinitions
{
    use HasSettableContainer;

    public function getClassDefinitions(): array
    {
        return [
            MembershipDatabaseDatastoreHandler::class => MembershipDatastoreHandler::class,
            MembershipDatastore::class => MembershipDatastoreInterface::class,
        ];
    }
}
