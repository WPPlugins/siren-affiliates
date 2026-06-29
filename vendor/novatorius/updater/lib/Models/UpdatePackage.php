<?php

namespace Novatorius\Updater\Models;

/**
 * Compatibility shim for Siren 2.x → 3.x upgrades. See sibling stub at
 * vendor/novatorius/api-manager-integration/lib/Strategies/LicenseKeyUpdaterStrategy.php
 * for the full explanation.
 *
 * Mirrors the 2.x signature so the LicenseKeyUpdaterStrategy stub can declare
 * a `?UpdatePackage` return type that satisfies the CanGetUpdatePackage
 * interface contract during the upgrade hook firing.
 */
class UpdatePackage
{
    protected string $package;
    protected string $newVersion;

    public function __construct(string $newVersion, string $package)
    {
        $this->newVersion = $newVersion;
        $this->package = $package;
    }

    public function getPackage(): string
    {
        return $this->package;
    }

    public function getNewVersion(): string
    {
        return $this->newVersion;
    }
}
