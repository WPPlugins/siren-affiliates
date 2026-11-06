<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Integrations\WordPress\Adapters;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Interfaces\CanConvertDatabaseStringToDateTime;
use Siren\Vendor\PHPNomad\Database\Interfaces\CanConvertToDatabaseDateString;

class DatabaseDateAdapter implements CanConvertToDatabaseDateString, CanConvertDatabaseStringToDateTime
{
    /** @inheritDoc */
    public function toDatabaseDateString(DateTime $dateTime): string
    {
        return $dateTime->format('Y-m-d H:i:s');
    }

    /** @inheritDoc */
    public function toDateTime(string $date): DateTime
    {
        return DateTime::createFromFormat('Y-m-d H:i:s', $date);
    }
}