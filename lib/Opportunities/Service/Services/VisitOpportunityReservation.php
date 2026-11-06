<?php

namespace Siren\Opportunities\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Opportunities\Core\Interfaces\VisitorOpportunityResolver;
use Siren\Opportunities\Core\Locators\OpportunityFromCookie;
use Siren\Opportunities\Core\Services\OpportunityCreateOrUpdateService;
use Siren\Opportunities\Service\LocatorGroups\VisitorOpportunity;

/**
 * Names the opportunity a visit will be recorded on before the visit is recorded.
 *
 * A visit that arrives while the org's engine is paused is queued, and the
 * sender still needs the opportunity id now: a headless store passes it to
 * Stripe as the checkout's `client_reference_id`, and the storefront script
 * writes it to the cart. So the endpoint settles the opportunity here and
 * hands it back, and the replayed visit adds to it.
 *
 * The opportunity is the one the visit would have used: the visitor's
 * existing active opportunity, found by the same locators the visit uses,
 * or a new empty one when it has none, or only a missing or expired one
 * ({@see VisitorOpportunityResolver::live()}). Creating the row is not
 * engine work. No engagement, metric, or event comes of it until the visit
 * replays.
 *
 * @see \Siren\Opportunities\Core\TriggerStrategies\SiteVisit The live path this mirrors.
 */
class VisitOpportunityReservation
{
    protected const ACTIVE = 'active';

    public function __construct(
        protected VisitorOpportunityResolver $resolver,
        protected VisitorOpportunity $visitorLocators,
        protected OpportunityCreateOrUpdateService $opportunities,
        protected OpportunityFromCookie $cookie
    ) {
    }

    /**
     * @param int|null $userId The platform user the visit names, if any.
     * @return int The opportunity id.
     * @throws DatastoreErrorException When a new opportunity could not be created.
     */
    public function reserve(?int $userId): int
    {
        $existing = $this->resolver->live(...$this->visitorLocators->build($userId));

        $opportunity = $existing !== null && $existing->getStatus() === self::ACTIVE
            ? $existing
            : $this->opportunities->createOrUpdateOpportunity(null);

        // The same cookie the live visit sets, which is also where the
        // X-Siren-OID response header is read from.
        $this->cookie->setOpportunityId($opportunity->getId());

        return $opportunity->getId();
    }
}
