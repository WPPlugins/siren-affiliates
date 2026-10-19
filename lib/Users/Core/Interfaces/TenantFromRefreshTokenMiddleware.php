<?php

namespace Siren\Users\Core\Interfaces;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;

/**
 * Resolves the tenant for the refresh endpoint from the refresh token's
 * own org claim — the caller holds no valid access token by definition.
 *
 * @see \Siren\SaaS\Auth\TenantContextFromRefreshTokenMiddleware
 */
interface TenantFromRefreshTokenMiddleware extends Middleware
{
}
