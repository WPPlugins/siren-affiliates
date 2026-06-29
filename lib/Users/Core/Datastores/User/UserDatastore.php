<?php

namespace Siren\Users\Core\Datastores\User;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Users\Core\Datastores\User\Interfaces\UserDatastore as UserDatastoreInterface;
use Siren\Users\Core\Datastores\User\Interfaces\UserDatastoreHandler;
use Siren\Users\Core\Models\User;

class UserDatastore implements UserDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(UserDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }

    /**
     * Gets a user by their email address.
     *
     * @param string $email
     * @return User
     * @throws RecordNotFoundException|DatastoreErrorException
     */
    public function getByEmail(string $email): User
    {
        /** @var User $result */
        $result = $this->datastoreHandler->findBy('email', $email);

        return $result;
    }
}
