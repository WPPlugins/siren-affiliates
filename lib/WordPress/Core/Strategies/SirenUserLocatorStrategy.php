<?php

namespace Siren\WordPress\Core\Strategies;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Roles\Strategies\SirenUserLocatorStrategy as SirenUserStrategyInterface;
use Siren\Vendor\PHPNomad\Integrations\WordPress\Auth\User;
use WP_User;

class SirenUserLocatorStrategy implements SirenUserStrategyInterface
{
    /** @inheritDoc */
    public function getAdmins(): array
    {
        return $this->usersInRoles(['administrator']);
    }

    /**
     * @inheritDoc
     *
     * WordPress has no property limits, so the property changes nothing.
     */
    public function getProgramManagers(?int $propertyId = null): array
    {
        return $this->usersInRoles(['administrator', 'siren_platform_manager', 'siren_program_manager']);
    }

    /**
     * Retrieves users who hold any of the specified Siren roles, plus every
     * administrator.
     *
     * @param string ...$roles One or more Siren role names, such as `program_manager`.
     * @return array Array of User objects representing users with any of the specified roles plus administrators.
     */
    public function getUsersWithAllRoles(string ...$roles): array
    {
        return $this->getUsersWithAnyRoles(...$roles);
    }

    /** @inheritDoc */
    public function getUsersWithAnyRoles(string ...$roles): array
    {
        return $this->usersInRoles(['administrator', ...array_values(array_map([self::class, 'wordPressRole'], $roles))]);
    }

    /**
     * The WordPress role that carries a Siren role: the name with the
     * `siren_` prefix. A name that already carries it is left alone.
     */
    public static function wordPressRole(string $role): string
    {
        return str_starts_with($role, 'siren_') || $role === 'administrator' ? $role : 'siren_' . $role;
    }

    /**
     * @param list<string> $roles WordPress role names.
     * @return User[]
     */
    protected function usersInRoles(array $roles): array
    {
        return Arr::map($this->findUsers(array_values(array_unique($roles))), fn(WP_User $user) => new User($user));
    }

    /**
     * Every WordPress user who holds at least one of the roles.
     *
     * @param list<string> $roles WordPress role names.
     * @return WP_User[]
     */
    protected function findUsers(array $roles): array
    {
        return (new \WP_User_Query(['role__in' => $roles]))->get_results();
    }
}
