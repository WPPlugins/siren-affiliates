<?php

namespace Novatorius\Updater\Interfaces;

use Novatorius\Updater\Models\UpdatePackage;

/**
 * Compatibility shim for Siren 2.x → 3.x upgrades. See sibling stub at
 * vendor/novatorius/api-manager-integration/lib/Strategies/LicenseKeyUpdaterStrategy.php
 * for the full explanation.
 *
 * PHPNomad's DI container (vendor/phpnomad/di/lib/Container.php:108) does an
 * `instanceof` check on the resolved class. Without this interface present at
 * its 2.x autoload path, the DI container rejects the LicenseKeyUpdaterStrategy
 * stub with "is not an instance of the abstraction" and the upgrade fatals.
 */
interface CanGetUpdatePackage
{
    public function getUpdatePackage(): ?UpdatePackage;
}
