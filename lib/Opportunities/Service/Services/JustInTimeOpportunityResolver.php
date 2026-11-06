<?php

namespace Siren\Opportunities\Service\Services;

use DateTimeImmutable;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService;
use Siren\Opportunities\Core\Interfaces\OpportunityPruningHold;
use Siren\Opportunities\Core\Interfaces\OpportunityPruningService;
use Siren\Opportunities\Core\Interfaces\VisitorOpportunityResolver;
use Siren\Opportunities\Core\Locators\OpportunityFromCookie;
use Siren\Opportunities\Core\Locators\OpportunityFromHeader;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Core\Services\OpportunityCreateOrUpdateService;

/**
 * Settles the visitor's opportunity when an engagement, sale, coupon or lead
 * needs it, replacing one that is missing or expired.
 *
 * Expired means pruning could remove it now, as the pruning service and the
 * org's pruning hold decide. Asking them here keeps the two from disagreeing:
 * an opportunity the pruner must keep is never replaced, and one it could
 * remove is never extended.
 *
 * A fresh opportunity replaces the visitor's tracking value only when the
 * locators read it, from the cookie or the X-Siren-OID header. An admin
 * screen that finds a shopper by their account alone leaves the admin's own
 * cookie alone.
 */
class JustInTimeOpportunityResolver implements VisitorOpportunityResolver
{
    public function __construct(
        protected OpportunityLocatorService $locators,
        protected OpportunityPruningService $pruning,
        protected OpportunityPruningHold $hold,
        protected OpportunityCreateOrUpdateService $opportunities,
        protected OpportunityFromCookie $cookie,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Each locator is asked in order, and the first live opportunity wins, so
     * an expired guest cookie never hides the opportunity a signed-in
     * visitor's account is bound to.
     */
    public function live(...$locators): ?Opportunity
    {
        foreach ($locators as $locator) {
            $opportunity = $this->locators->locateUsing($locator);

            if ($opportunity !== null && !$this->isExpired($opportunity)) {
                return $opportunity;
            }
        }

        return null;
    }

    public function resolve(...$locators): Opportunity
    {
        $opportunity = $this->live(...$locators);

        if ($opportunity !== null) {
            return $opportunity;
        }

        $opportunity = $this->opportunities->createOrUpdateOpportunity(null);

        if ($this->readsVisitorTracking($locators)) {
            $this->cookie->setOpportunityId($opportunity->getId());
        }

        return $opportunity;
    }

    /**
     * @param array<array-key, array{locator: string, transformer: callable}|string> $locators
     */
    protected function readsVisitorTracking(array $locators): bool
    {
        foreach ($locators as $locator) {
            $id = is_array($locator) ? $locator['locator'] : $locator;

            if (in_array($id, [OpportunityFromCookie::getId(), OpportunityFromHeader::getId()], true)) {
                return true;
            }
        }

        return false;
    }

    public function isExpired(Opportunity $opportunity): bool
    {
        try {
            return $this->pruning->isPrunable($opportunity->getId(), new DateTimeImmutable())
                && $this->hold->reason() === null;
        } catch (RecordNotFoundException $e) {
            return true;
        } catch (DatastoreErrorException $e) {
            // An opportunity that can't be checked is kept, as pruning keeps it.
            $this->logger->logException($e);

            return false;
        }
    }
}
