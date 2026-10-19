<?php

namespace Siren\Users\Service\Providers;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Siren\Users\Core\Interfaces\EntitlementTokenProvider;
use Siren\Users\Core\Interfaces\HasCapabilities;

/**
 * Reads the entitlement tokens off the signed-in session.
 *
 * The default binding, and the correct one wherever the plan belongs to the
 * account rather than to the build — the SaaS, where the session user carries
 * the org's tokens from the entitlement authority.
 *
 * A user with no capability concept at all (the WordPress single-tenant user)
 * yields null, which is unrestricted. WordPress therefore overrides this
 * binding with {@see \Siren\WordPress\Users\Strategies\BuildTierEntitlementTokenProvider},
 * where the plan is a property of the artifact instead.
 */
class SessionEntitlementTokenProvider implements EntitlementTokenProvider
{
    public function __construct(protected CurrentUserResolverStrategy $userResolver)
    {
    }

    /** @inheritDoc */
    public function getEntitlements(): ?array
    {
        $user = $this->userResolver->getCurrentUser();

        return $user instanceof HasCapabilities ? $user->getEntitlements() : null;
    }
}
