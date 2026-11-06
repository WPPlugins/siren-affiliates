<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Chrono\Interfaces;

use DateTimeImmutable;

/**
 * Returns an instant at the start of the given instant's calendar day
 * (00:00:00.000 in the instant's timezone).
 */
interface CanGetStartOfDay
{
    public function startOfDay(DateTimeImmutable $instant): DateTimeImmutable;
}
