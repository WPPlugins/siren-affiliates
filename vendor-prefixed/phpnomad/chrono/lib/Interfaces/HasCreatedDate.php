<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 18-October-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Chrono\Interfaces;

use DateTimeImmutable;

/**
 * Model capability for any record that tracks when it was created.
 */
interface HasCreatedDate
{
    public function getCreatedDate(): DateTimeImmutable;
}
