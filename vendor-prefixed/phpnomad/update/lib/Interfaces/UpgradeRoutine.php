<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Update\Interfaces;

interface UpgradeRoutine
{
    /**
     * Get the target version for the routine.
     *
     * @return string The target version.
     */
    public static function getTargetVersion(): string;

    /**
     * Execute the upgrade routine.
     *
     * @return void
     */
    public function up(): void;
}