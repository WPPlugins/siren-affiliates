<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Chrono\Interfaces;

use DateTimeImmutable;

/**
 * Reports whether a given instant lies in the future.
 *
 * Implementations typically inject a ClockStrategy via constructor
 * and compare the given instant against the current time.
 */
interface CanCheckIfFuture
{
    public function isFuture(DateTimeImmutable $instant): bool;
}
