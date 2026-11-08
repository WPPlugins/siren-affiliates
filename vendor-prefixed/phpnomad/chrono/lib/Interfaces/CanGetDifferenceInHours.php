<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Chrono\Interfaces;

use DateTimeImmutable;

/**
 * Computes the difference between two instants in whole hours.
 *
 * The result is the total elapsed hours. A negative result indicates
 * $b is before $a.
 */
interface CanGetDifferenceInHours
{
    public function diffInHours(DateTimeImmutable $a, DateTimeImmutable $b): int;
}
