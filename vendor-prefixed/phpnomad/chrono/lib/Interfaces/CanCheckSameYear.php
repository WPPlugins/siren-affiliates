<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 19-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Chrono\Interfaces;

use DateTimeImmutable;

/**
 * Reports whether two instants fall in the same calendar year.
 */
interface CanCheckSameYear
{
    public function isSameYear(DateTimeImmutable $a, DateTimeImmutable $b): bool;
}
