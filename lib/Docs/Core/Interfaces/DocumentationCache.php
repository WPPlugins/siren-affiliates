<?php

namespace Siren\Docs\Core\Interfaces;

use Siren\Vendor\PHPNomad\Cache\Interfaces\CacheStrategy;

/**
 * Where fetched documentation is kept between requests.
 *
 * The documentation service used to name the WordPress transient cache class
 * outright, so the hosted app, which has no transients, failed on every help
 * request. The service now asks for this interface and each platform binds
 * what it has.
 */
interface DocumentationCache extends CacheStrategy
{
}
