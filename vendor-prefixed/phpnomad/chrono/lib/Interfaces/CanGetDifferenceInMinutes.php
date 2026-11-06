<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Chrono\Interfaces;

use DateTimeImmutable;

/**
 * Computes the difference between two instants in whole minutes.
 *
 * The result is the total elapsed minutes. A negative result indicates
 * $b is before $a.
 */
interface CanGetDifferenceInMinutes
{
    public function diffInMinutes(DateTimeImmutable $a, DateTimeImmutable $b): int;
}
