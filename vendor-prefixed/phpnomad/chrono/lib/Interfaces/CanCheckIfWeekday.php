<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Chrono\Interfaces;

use DateTimeImmutable;

/**
 * Reports whether a given instant falls on a weekday.
 *
 * Logical inverse of CanCheckIfWeekend. Whether "weekday" excludes
 * regional weekend days (e.g. Friday-Saturday) is the implementation's choice.
 */
interface CanCheckIfWeekday
{
    public function isWeekday(DateTimeImmutable $instant): bool;
}
