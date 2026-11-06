<?php
/**
 * @license MIT
 *
 * Modified by Alex Standiford on 06-November-2026 using {@see https://github.com/BrianHenryIE/strauss}.
 */

namespace Siren\Vendor\PHPNomad\Privacy\Interfaces;

interface TrackingPermissionStrategy
{
    /**
     * Checks if the current request can be tracked.
     *
     * @return bool true if tracking is enabled, false otherwise.
     */
    public function canTrack(): bool;
}