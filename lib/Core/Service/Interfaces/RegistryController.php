<?php

namespace Siren\Core\Service\Interfaces;

use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;

/**
 * Marker interface for registry endpoints.
 *
 * Controllers implementing this interface return registry items that should be
 * transformed into the standard options response format by RegistryResponseInterceptor.
 *
 * @see \Siren\Core\Service\Interceptors\RegistryResponseInterceptor
 */
interface RegistryController extends Controller
{
}
