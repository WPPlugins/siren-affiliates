<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Events\Interfaces;

interface Event
{
    /**
     * Returns the unique identifier for this object.
     *
     * @return string The unique identifier for this object.
     */
    public static function getId(): string;
}