<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Database\Interfaces;

use DateTime;

interface CanConvertDatabaseStringToDateTime
{
    /**
     * Converts the specified string into a DateTime object.
     *
     * @param string $date
     * @return DateTime
     */
    public function toDateTime(string $date): DateTime;
}