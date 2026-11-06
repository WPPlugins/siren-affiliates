<?php

namespace Siren\Organizations\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Middleware;
use Siren\Users\Core\Interfaces\AuthFailureLimiter;

/**
 * Limits how many slugs one signed-in account may check or change.
 *
 * Slugs are unique across every org, so each answer of "taken" tells the
 * asker that some org holds that slug. Counting per account, and per client
 * address as a second ceiling, makes walking the list of orgs slow. It runs
 * after the sign-in and admin checks, so the account is known.
 */
class OrgSlugRateLimit implements Middleware
{
    public function __construct(
        protected AuthFailureLimiter $limiter,
        protected CurrentUserResolverStrategy $users,
    ) {
    }

    /** @inheritDoc */
    public function process(Request $request): void
    {
        $user = $this->users->getCurrentUser();

        $this->limiter->countAndGuard('user:' . ($user === null ? 0 : (int) $user->getId()));
    }
}
