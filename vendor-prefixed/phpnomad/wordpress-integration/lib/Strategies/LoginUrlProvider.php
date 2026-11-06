<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Strategies;

use Siren\Vendor\PHPNomad\Auth\Interfaces\LoginUrlProvider as LoginUrlProviderInterface;

class LoginUrlProvider implements LoginUrlProviderInterface
{
    public function getRegistrationUrl(): string
    {
        return wp_registration_url();
    }
}