<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Providers;

use Siren\Vendor\PHPNomad\Cache\Interfaces\HasDefaultTtl;

class DefaultCacheTtlProvider implements HasDefaultTtl
{
    public function getDefaultTtl(): ?int
    {
        return defined('NOMADIC_CACHE_TTL') ? (int) NOMADIC_CACHE_TTL : 604800;
    }
}