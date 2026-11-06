<?php

namespace Siren\Customers\Service\Services;

use Siren\Core\Services\OccurredAtContext;
use Siren\Transactions\Core\Services\TestSaleContext;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Customers\Core\Datastores\Customer\Interfaces\CustomerDatastore;
use Siren\Customers\Core\Datastores\CustomerCollaborator\Interfaces\CustomerCollaboratorDatastore;
use Siren\Customers\Core\Datastores\CustomerIdentity\Interfaces\CustomerIdentityDatastore;
use Siren\Customers\Core\Datastores\CustomerOpportunity\Interfaces\CustomerOpportunityDatastore;
use Siren\Customers\Core\Kinds\CustomerRecordKind;
use Siren\Customers\Core\Models\Customer;
use Siren\Customers\Core\Models\CustomerCollaborator;
use Siren\Customers\Core\Models\CustomerOpportunity;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\StoreRecords\Core\Interfaces\StoreIdentity;
use Siren\StoreRecords\Core\Models\StoreFact;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Service\Services\StoreIdentityService;

/**
 * Copies the older mapping rows into Siren's customer records, while both
 * are kept.
 *
 * Before customer records, a shopper was the opportunities their store ids
 * pointed at, and a lifetime link was a binding of an opportunity to a
 * collaborator. Every writer of those rows still writes them: sign-in, the
 * WordPress profile panel, the opportunity route, post-conversion binding,
 * Shopify and Stripe returning customers, connected sites, merges and
 * imports. This turns each one into the customer record it means:
 *
 * - **A store id on an opportunity** becomes an identity, under the
 *   integration its type names, and links the opportunity to that customer.
 *   It does so only when Siren already knows that customer, or the
 *   opportunity has engagements, so a signed-in visitor Siren never credited
 *   makes no customer.
 *   `user` is a WordPress account on a standalone site,
 *   `wordpress_user@property:5` one on a connected site, and
 *   `stripe_customer@property:5` a store's customer.
 * - **A binding to a collaborator** becomes a link from the opportunity's
 *   customer, and a customer with no identity when the opportunity has none,
 *   as a guest bound after a conversion does.
 * - **A binding removed** unlinks the customer from that collaborator.
 *
 * An opportunity is a browser, not a person. One browser can carry several
 * accounts: a merchant who signs in as a test customer, or switches into a
 * shopper's account to help them, writes each account onto the merchant's
 * own opportunity, and a family computer does the same. So an account on an
 * opportunity whose customer already holds another account at the same store
 * is someone else. It becomes a customer of its own and the opportunity stays
 * with the customer it has. Two opportunities with one account are still one
 * customer. A store id of `0`, or a WordPress account id that is no positive
 * number, names no one and makes no customer.
 *
 * It never merges two customers and never moves an opportunity from one
 * customer to another.
 */
class LegacyCustomerMirror
{
    public function __construct(
        protected StoreIdentityService $identityService,
        protected CustomerRecordKind $kind,
        protected CustomerDatastore $customers,
        protected CustomerIdentityDatastore $identities,
        protected CustomerOpportunityDatastore $customerOpportunities,
        protected CustomerCollaboratorDatastore $links,
        protected CustomerLinkService $linkService,
        protected MappingDatastore $mappings,
        protected OpportunityDatastore $opportunities,
        protected EngagementDatastore $engagements,
        protected LegacyCustomerWrites $legacy,
        protected DateFormatterService $dates
    ) {
    }

    /**
     * @throws DatastoreErrorException
     */
    public function mappingCreated(Mapping $mapping): void
    {
        if ($mapping->getLocalType() !== Opportunity::MAPPING_LOCAL_TYPE || $this->legacy->isWriting()) {
            return;
        }

        $opportunityId = $mapping->getLocalId();
        $id = trim((string) $mapping->getExternalId());

        if ($id === '' || $opportunityId <= 0) {
            return;
        }

        if ($mapping->getExternalType() === CustomerLinkService::BINDING_TYPE) {
            if ($this->isLive($opportunityId)) {
                $this->bindingCreated($opportunityId, (int) $id);
            }

            return;
        }

        $storeId = self::storeIdOf($mapping);

        if ($storeId !== null && $this->isLive($opportunityId)) {
            $this->storeIdCreated($opportunityId, ...$storeId);
        }
    }

    /**
     * A binding removed through an older path, such as the opportunity
     * route or the WordPress profile panel, unlinks the opportunity's
     * customer from that collaborator, so its other opportunities stop
     * earning for them too. Rows removed because their opportunity is gone
     * or erased change nothing here.
     *
     * @param array<string, mixed> $identity The deleted row's columns.
     * @throws DatastoreErrorException
     */
    public function mappingDeleted(array $identity): void
    {
        if (($identity['localType'] ?? null) !== Opportunity::MAPPING_LOCAL_TYPE
            || ($identity['externalType'] ?? null) !== CustomerLinkService::BINDING_TYPE
            || $this->legacy->isWriting()
        ) {
            return;
        }

        $opportunityId = (int) ($identity['localId'] ?? 0);
        $collaboratorId = (int) ($identity['externalId'] ?? 0);

        if ($collaboratorId <= 0 || !$this->isLive($opportunityId)) {
            return;
        }

        $customerId = $this->customerOf($opportunityId);

        if ($customerId !== null) {
            $this->linkService->unlink($customerId, $collaboratorId);
        }
    }

    /**
     * Brings one opportunity's older rows over, for the one-time import. It
     * writes no mapping rows, so the import leaves them as they were.
     *
     * @param list<Mapping> $rows The opportunity's mapping rows.
     * @return array{storeIds: int, links: int}
     * @throws DatastoreErrorException
     */
    public function importOpportunity(int $opportunityId, array $rows): array
    {
        $counts = ['storeIds' => 0, 'links' => 0];

        if ($opportunityId <= 0 || !$this->isLive($opportunityId)) {
            return $counts;
        }

        $bindings = [];
        $storeIds = [];

        foreach ($rows as $row) {
            $id = trim((string) $row->getExternalId());

            if ($id === '') {
                continue;
            }

            if ($row->getExternalType() === CustomerLinkService::BINDING_TYPE) {
                $bindings[] = (int) $id;
            } elseif (($storeId = self::storeIdOf($row)) !== null) {
                $storeIds[] = $storeId;
            }
        }

        // Store ids first, so a binding lands on the customer they name.
        foreach ($storeIds as [$propertyId, $integration, $platformId]) {
            $this->storeIdCreated($opportunityId, $propertyId, $integration, $platformId, $bindings !== []);
            $counts['storeIds']++;
        }

        foreach ($bindings as $collaboratorId) {
            $this->bindingCreated($opportunityId, $collaboratorId, false);
            $counts['links']++;
        }

        return $counts;
    }

    /**
     * An opportunity that is gone belongs to no customer.
     *
     * @throws DatastoreErrorException
     */
    public function opportunityDeleted(int $opportunityId): void
    {
        /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses) */
        $this->customerOpportunities->deleteWhere([['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId]]);
    }

    /**
     * The Property and integration an older store id type names, or null
     * when the type names no shopper.
     *
     * A store's test-mode customer, such as `stripe_test_customer`, names
     * no shopper. It is the merchant trying their own checkout, so it never
     * becomes a customer record.
     *
     * @return array{0: int, 1: string}|null
     */
    public static function scopeOf(string $type): ?array
    {
        if (preg_match('/^(user|wordpress_user|[a-z0-9_-]+_customer)(?:@property:(\d+))?\z/i', $type, $match) !== 1) {
            return null;
        }

        $base = strtolower($match[1]);
        $property = isset($match[2]) ? (int) $match[2] : 0;

        if ($base === 'user' || $base === 'wordpress_user') {
            return [$property, CustomerSubjectResolver::WORDPRESS_INTEGRATION];
        }

        $integration = substr($base, 0, -strlen('_customer'));

        return TestSaleContext::isTestIntegration($integration) ? null : [$property, $integration];
    }

    /**
     * The store, integration and store id an older row names a shopper by,
     * or null when it names no one.
     *
     * A row's type may name a shopper while its id does not: `0`, which a
     * store or WordPress uses for "nobody", or a WordPress account id that
     * is no positive number. Those name no one, so no two shoppers can meet
     * on them.
     *
     * @return array{0: int, 1: string, 2: string}|null
     */
    public static function storeIdOf(Mapping $row): ?array
    {
        $scope = self::scopeOf($row->getExternalType());
        $id = trim((string) $row->getExternalId());

        if ($scope === null || $id === '' || preg_match('/^0+\z/', $id) === 1) {
            return null;
        }

        if ($scope[1] === CustomerSubjectResolver::WORDPRESS_INTEGRATION && (preg_match('/^\d+\z/', $id) !== 1 || (int) $id <= 0)) {
            return null;
        }

        return [$scope[0], $scope[1], $id];
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function storeIdCreated(int $opportunityId, int $propertyId, string $integration, string $platformId, bool $bound = false): void
    {
        $fact = new StoreFact($propertyId, $integration, $platformId, ['lastSeenAt' => $this->dates->getDateStringOrNull(OccurredAtContext::recordNow())]);
        $existing = $this->identityService->find($this->kind, $fact);
        $owner = $this->customerOf($opportunityId);

        if ($existing === null && $owner !== null && $this->holdsAnotherAccount($owner, $propertyId, $integration, $platformId)) {
            // The opportunity is a browser another account already holds,
            // such as the merchant's own while they sign in as a test
            // customer or switch into a shopper's account. This account is
            // someone else. It never joins that customer, and the
            // opportunity stays with the customer it has.
            $owner = null;
        }

        // A store id on an opportunity Siren never credited, such as any
        // signed-in visitor's, makes no customer (decision G3).
        if ($existing === null && $owner === null && !$bound && !$this->referred($opportunityId)) {
            return;
        }

        if ($existing === null && $owner !== null) {
            // The opportunity's customer, such as one a binding made, takes the identity.
            try {
                $existing = $this->identities->create([
                    'customerId' => $owner,
                    'propertyId' => $propertyId,
                    'integration' => $integration,
                    'platformId' => $platformId,
                    'lastSeenAt' => $fact->getValue('lastSeenAt'),
                    'dateModified' => $fact->getValue('lastSeenAt'),
                ]);
            } catch (DuplicateEntryException $e) {
                $existing = $this->identityService->find($this->kind, $fact);
            }
        }

        $identity = $existing ?? $this->identityService->record($this->kind, $fact)->identity;

        if ($identity instanceof StoreIdentity) {
            $this->linkOpportunity($identity->getRecordId(), $opportunityId, $identity->getId());
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function bindingCreated(int $opportunityId, int $collaboratorId, bool $sync = true): void
    {
        if ($collaboratorId <= 0) {
            return;
        }

        $customerId = $this->customerOf($opportunityId);

        if ($customerId === null) {
            // The store ids already on the opportunity, such as the account
            // the WordPress profile panel bound, name the customer.
            foreach ($this->storeIdsOn($opportunityId) as [$propertyId, $integration, $platformId]) {
                $this->storeIdCreated($opportunityId, $propertyId, $integration, $platformId, true);
            }

            $customerId = $this->customerOf($opportunityId);
        }

        if ($customerId === null) {
            // A guest bound with no store id: a customer with no identity.
            /** @var Customer $customer */
            $customer = $this->customers->create(['lastSeenAt' => $this->dates->getDateStringOrNull(OccurredAtContext::recordNow())]);
            $this->linkOpportunity($customer->getId(), $opportunityId, null);
            // Another request may have linked the opportunity first.
            $customerId = $this->customerOf($opportunityId) ?? $customer->getId();
        }

        $linked = Rows::of($this->links->andWhere([
            ['column' => 'customerId', 'operator' => '=', 'value' => $customerId],
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
        ], 1), CustomerCollaborator::class);

        if ($linked === []) {
            try {
                $this->links->create(['customerId' => $customerId, 'collaboratorId' => $collaboratorId]);
            } catch (DuplicateEntryException $e) {
                // Linked by another request first.
            }
        }

        // The customer's other opportunities follow, so the older readers
        // see the link on every one of them.
        if ($sync) {
            $this->linkService->syncLegacy($customerId);
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function linkOpportunity(int $customerId, int $opportunityId, ?int $identityId): void
    {
        if ($this->customerOf($opportunityId) !== null) {
            return;
        }

        try {
            $this->customerOpportunities->create([
                'customerId' => $customerId,
                'opportunityId' => $opportunityId,
                'customerIdentityId' => $identityId,
            ]);
        } catch (DuplicateEntryException $e) {
            // Linked by another request first.
        }
    }

    /**
     * Whether the customer already holds a different account at this store
     * and integration. One customer is one person, and a person found by
     * their account is that one account at a store, so a second account there
     * is someone else. An identity the customer has under another
     * integration, such as the guest checkout that later made an account, is
     * no reason to keep them apart.
     *
     * @throws DatastoreErrorException
     */
    protected function holdsAnotherAccount(int $customerId, int $propertyId, string $integration, string $platformId): bool
    {
        return $this->identities->countAndWhere([
            ['column' => 'customerId', 'operator' => '=', 'value' => $customerId],
            ['column' => 'propertyId', 'operator' => '=', 'value' => $propertyId],
            ['column' => 'integration', 'operator' => '=', 'value' => $integration],
            ['column' => 'platformId', 'operator' => 'IS NOT NULL', 'value' => null],
            ['column' => 'platformId', 'operator' => '!=', 'value' => $platformId],
        ]) > 0;
    }

    /**
     * @throws DatastoreErrorException
     */
    public function customerOf(int $opportunityId): ?int
    {
        $links = Rows::of($this->customerOpportunities->andWhere([['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId]], 1), CustomerOpportunity::class);

        return $links === [] ? null : $links[0]->getCustomerId();
    }

    /**
     * The store ids that name a shopper on one opportunity.
     *
     * @return list<array{0: int, 1: string, 2: string}>
     * @throws DatastoreErrorException
     */
    protected function storeIdsOn(int $opportunityId): array
    {
        $found = [];

        foreach (Rows::of($this->mappings->andWhere([
            ['column' => 'localType', 'operator' => '=', 'value' => Opportunity::MAPPING_LOCAL_TYPE],
            ['column' => 'localId', 'operator' => '=', 'value' => $opportunityId],
        ]), Mapping::class) as $row) {
            $storeId = self::storeIdOf($row);

            if ($storeId !== null) {
                $found[] = $storeId;
            }
        }

        return $found;
    }

    /**
     * Whether Siren has credited, or may credit, anything to the opportunity.
     *
     * @throws DatastoreErrorException
     */
    public function referred(int $opportunityId): bool
    {
        return $this->engagements->countAndWhere([['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId]]) > 0;
    }

    /**
     * Whether the opportunity still exists and isn't erased.
     *
     * @throws DatastoreErrorException
     */
    public function isLive(int $opportunityId): bool
    {
        try {
            $opportunity = $this->opportunities->find($opportunityId);
        } catch (RecordNotFoundException $e) {
            return false;
        }

        return $opportunity instanceof Opportunity && !$opportunity->isErased();
    }
}
