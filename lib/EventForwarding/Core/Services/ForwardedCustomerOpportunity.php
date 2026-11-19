<?php

namespace Siren\EventForwarding\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Interfaces\OpportunityLocatorService;
use Siren\Opportunities\Core\Locators\OpportunityFromMappingTable;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Core\Services\OpportunityMergerService;

/**
 * Finds the opportunity of the customer a connected site's sale names, and
 * keeps the customer on one opportunity, as a site that runs Siren itself
 * does.
 *
 * A site that runs Siren itself finds a signed-in customer's opportunity
 * through the link between their WordPress user and the opportunity, after
 * the tracking cookie. That opportunity carries the customer's collaborator
 * bindings, so "Skip Already-Attributed Customers" and lifetime commissions
 * follow the customer from one sale to the next. A signed-in visit links the
 * customer to the opportunity it lands on, and signing in folds the
 * visitor's opportunity into the customer's own unless it belongs to another
 * account (see {@see \Siren\Opportunities\Core\Listeners\ResolveOpportunitiesOnLogin}).
 *
 * Cloud does the same with the customer a forwarded sale names, through the
 * same locator. The link is kept to the site's Property: a WordPress user is
 * `wordpress_user@property:5`, as the migration and the connector routes
 * store it, so a store only ever finds its own customers. A sale with no
 * Property names no customer here.
 *
 * A customer has one link. It is written with {@see MappingDatastore::createUnique()},
 * so two sales racing to link the same new customer leave one link, and the
 * loser finds the winner's.
 */
class ForwardedCustomerOpportunity
{
    public const LOCAL_TYPE = 'opportunity';

    public function __construct(
        protected OpportunityLocatorService $opportunities,
        protected MappingDatastore $mappings,
        protected OpportunityDatastore $opportunityRecords,
        protected OpportunityMergerService $merger,
        protected OpportunityStoreActivity $activity
    ) {
    }

    /**
     * The customer's opportunity, or null when the site has no link for them.
     *
     * @param array{type: string, id: string} $customer
     */
    public function find(array $customer, int $propertyId): ?Opportunity
    {
        $type = $this->linkType($customer, $propertyId);

        return $this->opportunities->locateUsing([
            'locator' => OpportunityFromMappingTable::getId(),
            'transformer' => fn(OpportunityFromMappingTable $locator) => $locator
                ->setExternalId($customer['id'])
                ->setExternalType($type),
        ]);
    }

    /**
     * The opportunity a sale for the customer is recorded on, given the one
     * the sale was attributed to: the one its tracking token names, or one
     * opened for its coupon.
     *
     * - A customer whose link is the attributed opportunity keeps it.
     * - A token's opportunity is linked or merged only when it is this
     *   store's (see {@see belongsToThisStore()}). A token can name any
     *   opportunity in the organization, so one this store did not open may
     *   be another store's guest, or an organization-wide sender's. Otherwise the sale goes on the customer's own
     *   opportunity, as signing in on WordPress points the cookie at the
     *   customer's own, or on the attributed one, unlinked, when the customer
     *   has none. An opportunity opened for this sale is this store's.
     * - A customer with no link is linked to the attributed opportunity, as a
     *   signed-in visit links them on a site that runs Siren itself.
     * - A customer linked to another opportunity keeps their own, and the
     *   attributed one is merged into it, as signing in merges a visitor's
     *   opportunity. The merge is recorded for this Property, so the store's
     *   old token still finds the opportunity that is left (see
     *   {@see MergeFollowingTrackingTokenResolver}).
     *
     * @param array{type: string, id: string} $customer
     * @param bool $opened Whether the attributed opportunity was opened for this sale.
     * @throws DatastoreErrorException
     */
    public function settle(array $customer, int $propertyId, Opportunity $attributed, bool $opened = false): Opportunity
    {
        $own = $this->find($customer, $propertyId);

        if ($own !== null && $own->getId() === $attributed->getId()) {
            return $attributed;
        }

        if (!$opened && !$this->belongsToThisStore($attributed->getId(), $customer, $propertyId)) {
            return $own ?? $attributed;
        }

        if ($own === null) {
            $linked = $this->link($customer, $propertyId, $attributed->getId());

            if ($linked === $attributed->getId()) {
                return $attributed;
            }

            $own = $this->opportunity($linked);
        }

        if ($own === null) {
            return $attributed;
        }

        $survivor = $this->merger->mergeOpportunities($own, $attributed);

        foreach ([$own, $attributed] as $merged) {
            if ($merged->getId() !== $survivor->getId()) {
                $this->recordMerge($merged->getId(), $survivor->getId(), $propertyId);
            }
        }

        return $survivor;
    }

    /**
     * Links the customer to an opportunity, unless they already have a link.
     *
     * @param array{type: string, id: string} $customer
     * @return int The opportunity the customer is linked to.
     * @throws DatastoreErrorException When the link was refused as a
     *         duplicate but no link can be found.
     */
    public function link(array $customer, int $propertyId, int $opportunityId): int
    {
        $linked = $this->linkedOpportunityId($customer, $propertyId);

        if ($linked !== null) {
            return $linked;
        }

        try {
            $this->mappings->createUnique([
                'localType' => self::LOCAL_TYPE,
                'localId' => $opportunityId,
                'externalType' => $this->linkType($customer, $propertyId),
                'externalId' => $customer['id'],
            ]);
        } catch (DuplicateEntryException $e) {
            // Another sale linked the customer first. Theirs is the link.
            return $this->linkedOpportunityId($customer, $propertyId)
                ?? throw new DatastoreErrorException('The customer\'s link was refused as a duplicate, but no link for them was found.', 0, $e);
        }

        return $opportunityId;
    }

    /**
     * Whether an opportunity is this store's to link or merge: Cloud opened
     * it while taking in this store's event, so it carries this store's
     * creation record (see {@see ForwardedBinding::CREATED_TYPE}), and
     * nothing on it comes from anyone else. Ownership is decided when the
     * opportunity is opened, so activity a store adds later never makes it
     * the owner. Activity no Property stamped counts as someone else's.
     *
     * @param array{type: string, id: string} $customer
     * @throws DatastoreErrorException
     */
    public function belongsToThisStore(int $opportunityId, array $customer, int $propertyId): bool
    {
        if ($this->belongsToSomeoneElse($opportunityId, $customer, $propertyId)) {
            return false;
        }

        if (!$this->openedBy($opportunityId, $propertyId)) {
            return false;
        }

        return !$this->activity->of($opportunityId, $propertyId)['other'];
    }

    /**
     * Whether an opportunity belongs to anyone but this customer: a customer
     * link of another customer in this Property, any customer link in another
     * Property, a WordPress user link with no Property, a Cloud account's
     * `user` link, or any other record kept to another Property. Such an
     * opportunity is never linked to or merged into this customer's, so one
     * store never moves another store's customers or bindings.
     *
     * "Another customer in this Property" is any link of a shopper type
     * other than this customer's own link. The shopper types are the ones a
     * site names its shoppers by: `wordpress_user` and every site customer
     * type ({@see SiteCustomerTypes::isSiteCustomerType()}), such as
     * `medusa_customer`. The rule runs the same way for each of them:
     *
     * - A link of the customer's own type with another id is another
     *   customer of that type.
     * - A link of another shopper type is another person, whatever its id,
     *   since each id names a shopper in its own type's records. A
     *   `medusa_customer` link keeps a `wordpress_user` off the opportunity,
     *   as a `wordpress_user` link keeps a `medusa_customer` off.
     *
     * A customer link of one of Cloud's own inbound sources in this Property,
     * such as `stripe_customer@property:5` or `stripe_test_customer@property:5`,
     * is not another customer. A store that takes payment through the
     * Property's Stripe connection knows one shopper by both types. A
     * WordPress-only Property holds only WordPress users and those Cloud
     * source links, so its answers are the ones it had before site customer
     * types.
     *
     * @param array{type: string, id: string} $customer
     */
    public function belongsToSomeoneElse(int $opportunityId, array $customer, int $propertyId): bool
    {
        /** @var array<int, Mapping> $links */
        $links = $this->mappings->andWhere([
            ['column' => 'localType', 'operator' => '=', 'value' => self::LOCAL_TYPE],
            ['column' => 'localId', 'operator' => '=', 'value' => $opportunityId],
        ]);
        $ownLink = $this->linkType($customer, $propertyId);

        foreach ($links as $link) {
            $type = $link->getExternalType();

            if ($type === $ownLink && (string) $link->getExternalId() === $customer['id']) {
                continue;
            }

            $linkProperty = ForwardedBinding::propertyOf($type);
            $plainType = ForwardedBinding::unqualify($type);

            if (
                $type === ForwardedBinding::USER_TYPE
                || $plainType === ForwardedBinding::SITE_USER_TYPE
                || SiteCustomerTypes::isSiteCustomerType($plainType)
                || ($linkProperty !== null && $linkProperty !== $propertyId)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * The opportunity with the given id, or null when Cloud has none.
     */
    public function opportunity(int $opportunityId): ?Opportunity
    {
        try {
            $opportunity = $this->opportunityRecords->find($opportunityId);
        } catch (RecordNotFoundException $e) {
            return null;
        }

        return $opportunity instanceof Opportunity ? $opportunity : null;
    }

    /**
     * The opportunity of the customer's first link, read straight from the
     * links, so a customer with more than one is still seen as linked.
     *
     * @param array{type: string, id: string} $customer
     */
    protected function linkedOpportunityId(array $customer, int $propertyId): ?int
    {
        /** @var array<int, Mapping> $links */
        $links = $this->mappings->andWhere([
            ['column' => 'localType', 'operator' => '=', 'value' => self::LOCAL_TYPE],
            ['column' => 'externalType', 'operator' => '=', 'value' => $this->linkType($customer, $propertyId)],
            ['column' => 'externalId', 'operator' => '=', 'value' => $customer['id']],
        ], 1);

        return $links === [] ? null : $links[0]->getLocalId();
    }

    /**
     * Whether Cloud opened the opportunity while taking in this store's
     * event.
     */
    protected function openedBy(int $opportunityId, int $propertyId): bool
    {
        return $this->mappings->andWhere([
            ['column' => 'localType', 'operator' => '=', 'value' => self::LOCAL_TYPE],
            ['column' => 'localId', 'operator' => '=', 'value' => $opportunityId],
            ['column' => 'externalType', 'operator' => '=', 'value' => ForwardedBinding::qualify(ForwardedBinding::CREATED_TYPE, $propertyId)],
        ], 1) !== [];
    }

    /**
     * Notes that an opportunity was merged into another for a Property.
     *
     * @throws DatastoreErrorException
     */
    protected function recordMerge(int $mergedId, int $survivorId, int $propertyId): void
    {
        try {
            $this->mappings->createUnique([
                'localType' => self::LOCAL_TYPE,
                'localId' => $survivorId,
                'externalType' => MergeFollowingTrackingTokenResolver::recordType($propertyId),
                'externalId' => (string) $mergedId,
            ]);
        } catch (DuplicateEntryException $e) {
            // Already recorded.
        }
    }

    /**
     * @param array{type: string, id: string} $customer
     */
    protected function linkType(array $customer, int $propertyId): string
    {
        return ForwardedBinding::qualify($customer['type'], $propertyId);
    }
}
