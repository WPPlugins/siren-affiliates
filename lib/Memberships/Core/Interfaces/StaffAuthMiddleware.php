<?php

namespace Siren\Memberships\Core\Interfaces;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;

/**
 * Gate for surfaces that describe the organization itself (its properties,
 * its plan usage) and so belong to the people who run it. Runs AFTER the
 * session gate. Platform implementations refuse a session whose only tie to
 * the org is a collaborator membership.
 *
 * Looser than {@see AdminAuthMiddleware}: admins and members both pass.
 *
 * @see \Siren\SaaS\Auth\RequiresStaffMiddleware
 * @see \Siren\Memberships\Core\Enums\Roles
 */
interface StaffAuthMiddleware extends Middleware
{
}
