<?php

namespace Siren\WordPress\Users\Strategies;

use Siren\Users\Core\Interfaces\EntitlementTokenProvider;

/**
 * Reports the tier the running WordPress build represents.
 *
 * On WordPress the plan is a property of the artifact, not of the account:
 * `bin/build.php` writes SIREN_TIER_ACTIVE into each tier's entry file and
 * strips the higher tiers' code, so the constant is the whole truth. This is
 * the one place on the PHP side that reads it.
 *
 * It lives here rather than behind {@see \Siren\Updates\Core\Interfaces\ProductProvider}
 * because the Lite build strips lib/Updates and lib/WordPress/Updates outright,
 * so that interface does not exist on the tier this gate most needs to hold.
 *
 * A missing constant means the plugin booted without its generated entry point,
 * which is a development checkout. That yields null — unrestricted — so trunk
 * behaves the way the SaaS does rather than failing on a condition that only
 * a developer ever sees.
 */
final class BuildTierEntitlementTokenProvider implements EntitlementTokenProvider
{
    /** @inheritDoc */
    public function getEntitlements(): ?array
    {
        $tier = defined('SIREN_TIER_ACTIVE') ? (string) \SIREN_TIER_ACTIVE : '';

        return $tier === '' ? null : [$tier];
    }
}
