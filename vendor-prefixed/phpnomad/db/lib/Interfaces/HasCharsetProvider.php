<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Interfaces;

interface HasCharsetProvider
{
    /**
     * Gets the specified character set.
     *
     * @return ?string
     */
    public function getCharset(): ?string;
}