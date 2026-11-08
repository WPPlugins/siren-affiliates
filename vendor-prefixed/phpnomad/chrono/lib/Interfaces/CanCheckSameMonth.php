<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Chrono\Interfaces;

use DateTimeImmutable;

/**
 * Reports whether two instants fall in the same calendar month.
 *
 * Both year and month must match. January 2025 and January 2026
 * return false.
 */
interface CanCheckSameMonth
{
    public function isSameMonth(DateTimeImmutable $a, DateTimeImmutable $b): bool;
}
