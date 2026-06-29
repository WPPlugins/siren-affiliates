<?php

namespace Siren\WordPress\Integration\Strategies;

use Siren\Vendor\PHPNomad\Update\Interfaces\StoredVersionDatastore;
use Siren\Core\Interfaces\VersionProvider;

/**
 * Version and storage provider for the free (wp.org) build.
 *
 * Replaces PluginDataDatastore when Novatorius packages are absent.
 * Reads the current version from the SIREN_PLUGIN_VERSION constant
 * defined in the generated plugin entry point.
 *
 * @see PluginDataDatastore
 */
class FreePluginData implements VersionProvider, StoredVersionDatastore
{
    /**
     * Gets the current plugin version from the build-time constant.
     *
     * @return string
     */
    public function getVersion(): string
    {
        return defined('SIREN_PLUGIN_VERSION') ? SIREN_PLUGIN_VERSION : '0.0.0';
    }

    /**
     * Gets the stored plugin version from WordPress options.
     *
     * @return string|null
     */
    public function getStoredVersion(): ?string
    {
        return (string)get_option('siren_version', null);
    }

    /**
     * Updates the stored plugin version in WordPress options.
     *
     * @param string $version The new version string to store.
     * @return void
     */
    public function updateStoredVersion(string $version): void
    {
        update_option('siren_version', $version);
    }
}
