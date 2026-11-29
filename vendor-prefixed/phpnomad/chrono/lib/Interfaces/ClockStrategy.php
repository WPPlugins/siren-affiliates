<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 29-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Chrono\Interfaces;

use Siren\Vendor\Psr\Clock\ClockInterface;

/**
 * Strategy for resolving the current point in time.
 *
 * Extends PSR-20 so any PSR-20 implementation (lcobucci/clock, symfony/clock,
 * test doubles) is structurally compatible without an adapter.
 */
interface ClockStrategy extends ClockInterface
{
}
