<?php

namespace Siren\Roles\Strategies;

use Siren\Vendor\PHPNomad\Auth\Interfaces\User;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;

/**
 * A locator that can let a failed read reach its caller.
 *
 * {@see SirenUserLocatorStrategy} logs a team store it cannot read and answers
 * an empty list, which suits an email that goes out on a best effort. A caller
 * that treats an empty list as "nobody is left", such as a waiting email that
 * checks its recipient, would skip a valid job for good on a database hiccup.
 * It asks here instead, and the failure makes its job try again.
 */
interface ReadsProgramManagersOrFails
{
    /**
     * The same people as {@see SirenUserLocatorStrategy::getProgramManagers()}.
     *
     * @param int|null $propertyId The property the email is about, when it is about one.
     * @return User[]
     * @throws DatastoreErrorException When the team, a user or a member's property limits could not be read.
     */
    public function getProgramManagersOrFail(?int $propertyId = null): array;
}
