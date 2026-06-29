<?php

namespace Novatorius\Integrations\ApiManager\Strategies;

use Novatorius\Updater\Interfaces\CanGetUpdatePackage;
use Novatorius\Updater\Models\UpdatePackage;

/**
 * Compatibility shim for upgrades from Siren 2.x to 3.x.
 *
 * Siren 2.x registered a pre_set_site_transient_update_plugins filter
 * (lib/WordPress/Core/Strategies/Initializer.php) that resolved
 * Novatorius\Updater\Interfaces\CanGetUpdatePackage from the DI container,
 * which was bound to the original LicenseKeyUpdaterStrategy living at
 * vendor/novatorius/api-manager-integration/lib/Strategies/.
 *
 * During an in-place upgrade via Plugin_Upgrader::install(), the upgrader
 * deletes the old plugin directory before firing post-install hooks, but
 * the 2.x filter closure is still registered in $wp_filter and runs in the
 * same PHP request. Without files at these exact paths, the 2.x autoloader
 * cannot find the class and the upgrade fatals mid-flight, leaving the site
 * half-upgraded.
 *
 * The shim is intentionally minimal:
 *   - No constructor → DI instantiates via `new LicenseKeyUpdaterStrategy()`
 *     without trying to resolve the 6 typed deps that 2.x required (some of
 *     those concrete impls live in lib/WordPress/ which has just been
 *     swapped, so resolving them would crash).
 *   - implements CanGetUpdatePackage → satisfies PHPNomad DI container's
 *     instanceof check at vendor/phpnomad/di/lib/Container.php:108.
 *   - getUpdatePackage() returns null → 2.x's checkForUpdates() takes its
 *     "no update available" branch and returns the transient unmodified.
 *
 * These shims ship ONLY in WordPress builds (essentials and lite) via
 * bin/build.php. They are not part of composer-managed vendor and are not
 * copied into the SaaS image (saas/Dockerfile copies lib/ and saas/ only).
 *
 * Safe to remove once no live customer is on Siren 2.x.
 */
class LicenseKeyUpdaterStrategy implements CanGetUpdatePackage
{
    public function getUpdatePackage(): ?UpdatePackage
    {
        return null;
    }
}
