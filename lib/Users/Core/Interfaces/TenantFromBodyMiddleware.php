<?php

namespace Siren\Users\Core\Interfaces;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;

/**
 * Resolves the tenant for PRE-SESSION endpoints (login, register) from
 * the request body's org reference — there is no token to read it from
 * yet. Platform implementations bind their resolution here.
 *
 * @see \Siren\SaaS\Auth\TenantContextFromBodyMiddleware
 */
interface TenantFromBodyMiddleware extends Middleware
{
}
