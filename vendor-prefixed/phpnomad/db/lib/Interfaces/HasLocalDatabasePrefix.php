<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Interfaces;

interface HasLocalDatabasePrefix
{
    /**
     * Gets the database prefix.
     * @return string
     */
    public function getLocalDatabasePrefix(): string;
}