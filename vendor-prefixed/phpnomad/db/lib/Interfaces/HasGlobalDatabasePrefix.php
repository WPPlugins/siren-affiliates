<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Interfaces;

interface HasGlobalDatabasePrefix
{
    /**
     * Gets the database prefix.
     * @return string
     */
    public function getGlobalDatabasePrefix(): string;
}