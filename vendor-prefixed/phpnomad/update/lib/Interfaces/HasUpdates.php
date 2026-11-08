<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 08-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Update\Interfaces;

interface HasUpdates
{
    /**
     * @return class-string<UpgradeRoutine>[]
     */
    public function getRoutines(): array;
}