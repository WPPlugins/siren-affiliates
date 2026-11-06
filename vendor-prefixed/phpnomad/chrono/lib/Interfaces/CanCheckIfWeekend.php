<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Chrono\Interfaces;

use DateTimeImmutable;

/**
 * Reports whether a given instant falls on a weekend day.
 *
 * Whether "weekend" means Saturday and Sunday or follows a regional
 * convention (e.g. Friday and Saturday) is the implementation's choice.
 */
interface CanCheckIfWeekend
{
    public function isWeekend(DateTimeImmutable $instant): bool;
}
