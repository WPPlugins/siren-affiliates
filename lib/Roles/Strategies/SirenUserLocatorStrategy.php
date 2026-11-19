<?php

namespace Siren\Roles\Strategies;

use Siren\Vendor\PHPNomad\Auth\Interfaces\User;

/**
 * Finds the people who hold Siren roles, for the emails Siren sends them.
 *
 * Role names are the Siren role names ({@see \Siren\Roles\Enums\Roles}),
 * unprefixed. Each platform maps them onto its own users.
 */
interface SirenUserLocatorStrategy
{
    /**
     * The people every email addressed to admins goes to: an org's active
     * admins on Siren Cloud, and the site's administrators on WordPress.
     *
     * Approval requests for applicants and the notifications the "Admins"
     * audience names go here. Only admins receive them on either platform.
     *
     * @return User[]
     */
    public function getAdmins(): array;

    /**
     * The people emails meant for whoever runs programs go to: approval
     * requests for applicants and program changes, and the notifications the
     * "Admins" audience names. On Siren Cloud that is the org's active
     * admins, platform managers and program managers. On WordPress it is the
     * administrators and the Siren Platform Managers and Program Managers.
     *
     * Viewers, payout managers and collaborators never receive them.
     *
     * @param int|null $propertyId The property the email is about, when it
     *        is about one. A member whose access is limited to other
     *        properties is left out. Admins run every property.
     * @return User[]
     */
    public function getProgramManagers(?int $propertyId = null): array;

    /**
     * Retrieves users who hold any of the specified roles, admins included.
     *
     * @param string ...$roles One or more Siren role names.
     * @return User[] Array of User objects representing users with any of the specified roles.
     */
    public function getUsersWithAllRoles(string ...$roles): array;

    /**
     * Retrieves users who hold any of the specified roles, admins included.
     *
     * @param string ...$roles One or more Siren role names.
     * @return User[] Array of User objects representing users with any of the specified roles.
     */
    public function getUsersWithAnyRoles(string ...$roles): array;
}
