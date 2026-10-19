<?php

namespace Siren\Users\Core\Datastores\User\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Users\Core\Models\User;

interface UserDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Gets the user whose address is exactly this one, ignoring only the
     * letter case of A to Z.
     *
     * An address that only looks the same, such as one with an accented or
     * full-width letter or a trailing space, finds nothing. So does any
     * address holding a byte outside printable ASCII.
     *
     * @param string $email
     * @return User
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     *
     * @see \Siren\Core\Support\ExactEmailAddress
     */
    public function getByEmail(string $email): User;

    /**
     * Whether a new account under this address would clash with an existing
     * one. The database compares addresses under its collation, so this also
     * counts an account whose address only looks like this one, which the
     * unique index on the address would refuse.
     *
     * Registration asks this. Sign-in never does: it must not pick an account
     * by a look-alike address. Use {@see getByEmail()} for that.
     *
     * @param string $email
     * @return bool
     * @throws \Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException
     */
    public function addressIsTaken(string $email): bool;
}
