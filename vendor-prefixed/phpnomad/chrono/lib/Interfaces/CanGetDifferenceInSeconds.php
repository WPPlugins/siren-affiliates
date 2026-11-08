<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Chrono\Interfaces;

use DateTimeImmutable;

/**
 * Computes the difference between two instants in whole seconds.
 *
 * The result is the total elapsed seconds. A negative result indicates
 * $b is before $a.
 */
interface CanGetDifferenceInSeconds
{
    public function diffInSeconds(DateTimeImmutable $a, DateTimeImmutable $b): int;
}
