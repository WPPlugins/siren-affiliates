<?php

namespace Siren\Opportunities\Core\Interfaces;

use Siren\Opportunities\Core\Models\Opportunity;

/**
 * Finds the opportunity a shopper's own sale, lead or coupon use is raised on.
 *
 * The integrations ask this when a shopper places an order, submits a form or
 * applies a coupon. A site that runs its own engine finds the shopper's
 * opportunity with the locators it is handed, as
 * {@see OpportunityLocatorService::locateUsing()} does. A site connected to
 * Siren Cloud keeps no opportunities for its shoppers, because Cloud does, so
 * it answers with one that stands for the shopper and names nothing on the
 * site. The forwarded event carries the shopper's tracking token in its
 * place, and Cloud decides who the shopper is.
 */
interface ShopperOpportunityLocator
{
    /**
     * The opportunity to raise the shopper's event on, or null when there is none.
     *
     * @param array{locator: string, transformer: callable}|string ...$locators How the site finds the shopper's opportunity in its own records, in order.
     */
    public function locateUsing(...$locators): ?Opportunity;
}
