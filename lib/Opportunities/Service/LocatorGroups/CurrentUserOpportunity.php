<?php

namespace Siren\Opportunities\Service\LocatorGroups;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentUserResolverStrategy;

/**
 * Current user opportunity locator group.
 *
 * Used when processing real-time user actions (coupon applications, site visits, content interactions)
 * where we need to resolve from the current session. Wraps VisitorOpportunityLocators with the
 * current logged-in user's ID.
 */
class CurrentUserOpportunity
{
    protected CurrentUserResolverStrategy $currentUserResolver;
    protected VisitorOpportunity $visitorLocators;

    public function __construct(
        CurrentUserResolverStrategy $currentUserResolver,
        VisitorOpportunity $visitorLocators
    ) {
        $this->currentUserResolver = $currentUserResolver;
        $this->visitorLocators = $visitorLocators;
    }

    /**
     * Build locator set for the currently logged-in user.
     *
     * @return array Array of locator configurations compatible with OpportunityLocatorService::locateUsing()
     */
    public function build(): array
    {
        $currentUser = $this->currentUserResolver->getCurrentUser();
        $userId = $currentUser && $currentUser->getId() > 0 ? $currentUser->getId() : null;

        return $this->visitorLocators->build($userId);
    }
}
