<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Interfaces;

interface HasLanguage
{
    /** Gets a language string. */
    public function getLanguage(): ?string;
}