<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Providers;

use Siren\Vendor\PHPNomad\Auth\Interfaces\SecretProvider as SecretProviderInterface;

class SecretProvider implements SecretProviderInterface
{
    public function getSecret(): string
    {
        return AUTH_SALT;
    }
}