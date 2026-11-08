<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Loader\Interfaces;
interface HasLoadCondition
{
    /**
     * Returns true if the item should load.
     *
     * @return bool
     */
    public function shouldLoad(): bool;
}