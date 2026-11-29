<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Chrono\Interfaces;

use DateTimeImmutable;

/**
 * Returns an instant at the start of the given instant's calendar year
 * (January 1 at 00:00:00.000 in the instant's timezone).
 */
interface CanGetStartOfYear
{
    public function startOfYear(DateTimeImmutable $instant): DateTimeImmutable;
}
