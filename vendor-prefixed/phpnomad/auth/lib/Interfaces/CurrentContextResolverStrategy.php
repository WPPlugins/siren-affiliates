<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Auth\Interfaces;

use Siren\Vendor\PHPNomad\Auth\Enums\SessionContexts;

interface CurrentContextResolverStrategy
{
    /**
     * Gets the current context.
     *
     * @return SessionContexts::* The current context.
     */
    public function getCurrentContext(): string;
}