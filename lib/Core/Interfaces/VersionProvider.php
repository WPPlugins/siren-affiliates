<?php

namespace Siren\Core\Interfaces;

/**
 * Provides the current plugin version string.
 *
 * Platform-agnostic alternative to the Novatorius VersionProvider,
 * allowing version tracking without the license/updater packages.
 */
interface VersionProvider
{
    /**
     * Gets the current plugin version.
     *
     * @return string
     */
    public function getVersion(): string;
}
