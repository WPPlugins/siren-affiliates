<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Strategies;

use Siren\Vendor\PHPNomad\Auth\Interfaces\HashStrategy as HashStrategyInterface;

class HashStrategy implements HashStrategyInterface
{
    public function generateHash(int $characterCount = 32): string
    {
        return wp_generate_password($characterCount, false);
    }
}