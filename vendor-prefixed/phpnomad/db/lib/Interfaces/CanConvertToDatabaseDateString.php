<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Interfaces;

use DateTime;

interface CanConvertToDatabaseDateString
{
    /**
     * Converts the specified DateTime object into a string.
     *
     * @param DateTime $dateTime
     * @return string
     */
    public function toDatabaseDateString(DateTime $dateTime): string;
}