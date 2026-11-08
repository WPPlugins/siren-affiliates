<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Chrono\Interfaces;

use DateTimeImmutable;

/**
 * Reports whether a given instant lies between two other instants.
 *
 * Inclusivity of the boundaries is left to the implementation; document
 * the choice in concrete classes that need to be explicit.
 */
interface CanCheckBetween
{
    public function isBetween(
        DateTimeImmutable $instant,
        DateTimeImmutable $start,
        DateTimeImmutable $end
    ): bool;
}
