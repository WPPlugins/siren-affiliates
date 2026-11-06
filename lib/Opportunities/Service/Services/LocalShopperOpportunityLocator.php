<?php

namespace Siren\Opportunities\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService;
use Siren\Opportunities\Core\Interfaces\ShopperOpportunityLocator;
use Siren\Opportunities\Core\Interfaces\VisitorOpportunityResolver;
use Siren\Opportunities\Core\Models\Opportunity;

/**
 * Finds a shopper's opportunity in the store's own records, with the
 * locators the integration hands it.
 *
 * Every edition runs its own engine and keeps its own opportunities, so this
 * is the answer there. The Siren Cloud connector binds its own, since Siren
 * Cloud keeps the shopper's opportunity.
 */
class LocalShopperOpportunityLocator implements ShopperOpportunityLocator
{
    public function __construct(
        protected OpportunityLocatorService $opportunities,
        protected VisitorOpportunityResolver $resolver,
        protected LoggerStrategy $logger
    ) {
    }

    public function locateUsing(...$locators): ?Opportunity
    {
        return $this->opportunities->locateUsing(...$locators);
    }

    public function resolve(...$locators): ?Opportunity
    {
        try {
            return $this->resolver->resolve(...$locators);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'A shopper event could not get a fresh opportunity.');

            return null;
        }
    }
}
