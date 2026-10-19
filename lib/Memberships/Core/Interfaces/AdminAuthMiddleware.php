<?php

namespace Siren\Memberships\Core\Interfaces;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;

/**
 * Gate for org-admin-only surfaces (member management). Runs AFTER the
 * session gate; platform implementations check the authenticated
 * user's membership role.
 *
 * @see \Siren\SaaS\Auth\RequiresAdminMiddleware
 * @see \Siren\Memberships\Core\Enums\Roles
 */
interface AdminAuthMiddleware extends Middleware
{
}
