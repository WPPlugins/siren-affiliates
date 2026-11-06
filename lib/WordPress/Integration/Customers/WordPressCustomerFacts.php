<?php

namespace Siren\WordPress\Integration\Customers;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Commerce\Models\CustomerFact;
use Siren\Customers\Service\Services\CustomerEmailHasher;
use Siren\Opportunities\Core\Interfaces\ShopperOpportunityLocator;
use Siren\Opportunities\Service\LocatorGroups\VisitorOpportunity;

/**
 * Turns what a WordPress site knows about a shopper into a customer fact.
 *
 * The email is hashed here, the moment it is read, and only the hash leaves.
 * A site that keeps its own records hashes under its own key. A site
 * connected to Siren Cloud hashes under the org's key, which Cloud handed
 * it. When no key is at hand, the fact carries no hash, and the customer is
 * known by their account only.
 *
 * A WordPress account is named under the `wordpress` integration, whatever
 * plugin it bought through. A guest is named under the store plugin that
 * took the order.
 */
class WordPressCustomerFacts
{
    public function __construct(
        protected CustomerEmailHasher $hasher,
        protected ShopperOpportunityLocator $opportunities,
        protected VisitorOpportunity $visitorLocators
    ) {
    }

    /**
     * The shopper's opportunity in this request, made fresh when they have
     * none, or only an expired one, so the customer is never linked to an
     * opportunity pruning could remove. Null only when a fresh one could not
     * be written. On a site that forwards to Siren Cloud it is the stand-in
     * `0`, which the forwarder swaps for the shopper's token.
     */
    public function shopperOpportunity(?int $userId = null): ?int
    {
        return $this->opportunities->resolve(...$this->visitorLocators->build($userId))?->getId();
    }

    /**
     * A fact about a store customer or guest.
     *
     * @param string $integration The store plugin's id for a guest, such as `wc`.
     * @param int|null $userId The WordPress account, when the shopper has one.
     * @param string|null $guestId The store plugin's own id for a guest, when it keeps one.
     */
    public function fact(
        string $integration,
        ?int $userId,
        ?string $guestId,
        #[\SensitiveParameter] ?string $email,
        #[\SensitiveParameter] ?string $name,
        ?int $opportunityId
    ): CustomerFact {
        $hash = null;

        try {
            $hash = $email === null ? null : $this->hasher->hash($email);
        } catch (DatastoreErrorException $e) {
            // No key at hand. The customer is known by their account only.
        }

        $account = $userId !== null && $userId > 0;

        return new CustomerFact(
            $account ? CustomerFact::WORDPRESS : $integration,
            $account ? (string) $userId : $guestId,
            $hash?->getHash(),
            $hash?->getKeyId(),
            $name,
            $opportunityId,
            null
        );
    }

    /**
     * The name a shopper gave, from their first and last name, or null.
     */
    public static function nameOf(?string $first, ?string $last, ?string $fallback = null): ?string
    {
        $name = trim(trim((string) $first) . ' ' . trim((string) $last));

        if ($name !== '') {
            return $name;
        }

        $fallback = trim((string) $fallback);

        return $fallback === '' ? null : $fallback;
    }
}
