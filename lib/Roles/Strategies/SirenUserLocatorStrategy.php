<?php

namespace Siren\Roles\Strategies;

use Siren\Vendor\PHPNomad\Auth\Interfaces\User;

interface SirenUserLocatorStrategy
{
    /**
     * Retrieves users who have any of the specified roles.
     *
     * @param string ...$roles One or more role names to filter by. Users must have at least one of the specified roles.
     * @return User[] Array of User objects representing users with any of the specified roles.
     */
    public function getUsersWithAllRoles(string ...$roles): array;

    /**
     * Retrieves users who have any of the specified roles.
     *
     * @param string ...$roles One or more role names to filter by. Users must have at least one of the specified roles.
     * @return User[] Array of User objects representing users with any of the specified roles.
     */
    public function getUsersWithAnyRoles(string ...$roles): array;
}