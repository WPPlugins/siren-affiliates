<?php

namespace Siren\Users\Core\Datastores\User;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Core\Support\ExactEmailAddress;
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

    /** The same handler, typed for the where queries the address lookups run. */
    protected UserDatastoreHandler $users;

    public function __construct(UserDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
        $this->users = $datastoreHandler;
    }

    /**
     * @inheritDoc
     *
     * The SQL match runs under the column's collation, utf8mb4_unicode_ci on
     * Siren Cloud, and only narrows the rows. Each one is then compared
     * exactly, so a look-alike address never picks someone else's account.
     */
    public function getByEmail(string $email): User
    {
        foreach ($this->rowsTheDatabaseMatches($email) as $user) {
            if ($user instanceof User && ExactEmailAddress::same($user->getEmail(), $email)) {
                return $user;
            }
        }

        throw new RecordNotFoundException('No account has exactly this email address.');
    }

    /** @inheritDoc */
    public function addressIsTaken(string $email): bool
    {
        return $this->rowsTheDatabaseMatches($email) !== [];
    }

    /**
     * Every account the database calls equal to this address. The unique
     * index allows one, but nothing here relies on it.
     *
     * @return array<int, mixed>
     * @throws DatastoreErrorException
     */
    protected function rowsTheDatabaseMatches(string $email): array
    {
        if ($email === '') {
            return [];
        }

        return $this->users->andWhere([
            ['column' => 'email', 'operator' => '=', 'value' => $email],
        ], 20);
    }
}
