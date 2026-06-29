<?php

namespace Siren\WordPress\Core\Strategies;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Roles\Strategies\SirenUserLocatorStrategy as SirenUserStrategyInterface;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Auth\User;
use WP_User;

class SirenUserLocatorStrategy implements SirenUserStrategyInterface
{
    /**
     * Retrieves users who have any of the specified roles, including administrators who are automatically included in the result set.
     *
     * @param string ...$roles One or more role names to filter by. Users must have at least one of the specified roles.
     * @return array Array of User objects representing users with any of the specified roles plus administrators.
     * @see SirenUserStrategyInterface::getUsersWithAllRoles()
     */
    public function getUsersWithAllRoles(string ...$roles): array
    {
        $query = new \WP_User_Query([
            'role__in' => array_merge(['administrator'], $roles)
        ]);

        return Arr::map($query->get_results(), fn(WP_User $user) => new User($user));
    }

    public function getUsersWithAnyRoles(string ...$roles): array
    {
        $query = new \WP_User_Query([
            'role__in' => ['administrator', $roles]
        ]);

        return Arr::map($query->get_results(), fn(WP_User $user) => new User($user));
    }
}