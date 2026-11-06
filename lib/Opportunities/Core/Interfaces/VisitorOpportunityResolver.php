<?php

namespace Siren\Opportunities\Core\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Opportunities\Core\Models\Opportunity;

/**
 * Settles the visitor's opportunity at the moment something needs it.
 *
 * The cookie, X-Siren-OID or X-Siren-Token can name an opportunity that was
 * pruned, or one that pruning could remove now because nothing binds it to
 * anyone and none of its engagements still counts. Neither is the visitor's
 * any more. Whatever needs the visitor's opportunity for an engagement, a
 * sale, a coupon or a lead asks here, so a returning visitor gets a fresh
 * opportunity and the event is still recorded. An opportunity with a binding
 * or an unexpired engagement is always kept.
 */
interface VisitorOpportunityResolver
{
    /**
     * The opportunity the locators name, or null when they name none, or one
     * that is missing or expired.
     *
     * @param array{locator: string, transformer: callable}|string ...$locators
     */
    public function live(...$locators): ?Opportunity;

    /**
     * The opportunity {@see live()} finds, or a fresh one that replaces it.
     * A fresh opportunity is written to the visitor's tracking cookie.
     *
     * @param array{locator: string, transformer: callable}|string ...$locators
     * @throws DatastoreErrorException When a fresh opportunity could not be created.
     */
    public function resolve(...$locators): Opportunity;

    /**
     * Whether the opportunity is expired: pruning could remove it now.
     */
    public function isExpired(Opportunity $opportunity): bool;
}
