<?php

namespace Siren\FeatureFlagDefaults\Core\Services;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Configs\Core\Interfaces\FeatureFlags;
use Siren\FeatureFlagDefaults\Core\Interfaces\NewOrgFeatureFlagDefaults;

/**
 * Gives a new org the flags the platform turns on for new orgs.
 *
 * Writes each into the org in the tenant context, through its own feature
 * flags, so the org answers for itself from then on. Writing a flag that is
 * already on changes nothing, so running it again is safe.
 *
 * A flag that cannot be read or written is logged and left off. A new org
 * then starts without the flagged work, which is the flag's default, and
 * signup goes on.
 */
class NewOrgFeatureFlags
{
    public function __construct(
        protected NewOrgFeatureFlagDefaults $defaults,
        protected FeatureFlags $flags,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Whether the flag is on for orgs created from now on, so a screen shown
     * before the org exists, such as signup, can match what the org will
     * get. A default that cannot be read counts as off.
     */
    public function isOnForNewOrgs(string $flag): bool
    {
        try {
            return in_array($flag, $this->defaults->onForNewOrgs(), true);
        } catch (\Throwable $e) {
            $this->logger->warning('Could not read the feature flags for new orgs, so ' . $flag . ' counts as off: ' . $e->getMessage());

            return false;
        }
    }

    /**
     * Turns on, for the org in the tenant context, every flag that is on for
     * new orgs.
     */
    public function applyToCurrentOrg(): void
    {
        try {
            $flags = $this->defaults->onForNewOrgs();
        } catch (\Throwable $e) {
            $this->logger->warning('Could not read the feature flags for new orgs, so this org starts with none: ' . $e->getMessage());

            return;
        }

        foreach ($flags as $flag) {
            try {
                $this->flags->set($flag, true);
            } catch (\Throwable $e) {
                $this->logger->warning("Could not turn on {$flag} for a new org: " . $e->getMessage());
            }
        }
    }
}
