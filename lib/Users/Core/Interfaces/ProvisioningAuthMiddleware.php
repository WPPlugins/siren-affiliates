<?php

namespace Siren\Users\Core\Interfaces;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;

/**
 * Machine-to-machine gate for provisioning surfaces: endpoints only the
 * provisioning/billing spine may call, authenticated by a shared
 * platform secret rather than a user session.
 *
 * @see \Siren\SaaS\Auth\ProvisioningAuthMiddleware
 */
interface ProvisioningAuthMiddleware extends Middleware
{
}
