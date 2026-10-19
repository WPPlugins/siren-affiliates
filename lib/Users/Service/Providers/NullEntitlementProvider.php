<?php

namespace Siren\Users\Service\Providers;

use Siren\Users\Core\Enums\EntitlementStatus;
use Siren\Users\Core\Interfaces\EntitlementProvider;
use Siren\Users\Core\Models\EntitlementCheck;

/**
 * Default entitlement provider for environments without an entitlement
 * authority (dev, tests, WordPress builds). Always reports Active with no
 * entitlements, so the login gate never blocks those environments.
 *
 * @see \Siren\Users\Core\Interfaces\EntitlementProvider
 * @see \Siren\Users\Service\Services\AuthService
 */
class NullEntitlementProvider implements EntitlementProvider
{
    /**
     * @inheritDoc
     */
    public function check(string $email): EntitlementCheck
    {
        return new EntitlementCheck(EntitlementStatus::Active, [], 'not-configured');
    }

    /**
     * @inheritDoc
     */
    public function checkByOrgRef(string $orgRef): EntitlementCheck
    {
        return new EntitlementCheck(EntitlementStatus::Active, [], 'not-configured');
    }

    /**
     * @inheritDoc
     *
     * Not authoritative: with no entitlement authority configured, sessions
     * carry no capability truth and are treated as unrestricted.
     */
    public function isAuthoritative(): bool
    {
        return false;
    }
}
