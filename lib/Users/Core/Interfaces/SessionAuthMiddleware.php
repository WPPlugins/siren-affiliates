<?php

namespace Siren\Users\Core\Interfaces;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;

/**
 * The authenticated-session gate for user-facing endpoints.
 *
 * Platform implementations bind their session verification here — the
 * SaaS binds its JWT middleware (verifies the bearer, rejects
 * blacklisted tokens, resolves the current user, and sets the tenant
 * context). Same seam shape as
 * {@see \Siren\Events\Core\Interfaces\EventIngestionAuthMiddleware}.
 *
 * @see \Siren\SaaS\Auth\JwtAuthMiddleware
 */
interface SessionAuthMiddleware extends Middleware
{
}
