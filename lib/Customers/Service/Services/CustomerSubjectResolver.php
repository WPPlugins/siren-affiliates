<?php

namespace Siren\Customers\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Customers\Core\Datastores\Customer\Interfaces\CustomerDatastore;
use Siren\Customers\Core\Datastores\CustomerIdentity\Interfaces\CustomerIdentityDatastore;
use Siren\Customers\Core\Datastores\CustomerOpportunity\Interfaces\CustomerOpportunityDatastore;
use Siren\Customers\Core\Models\Customer;
use Siren\Customers\Core\Models\CustomerDataSubject;
use Siren\Customers\Core\Models\CustomerIdentity;
use Siren\Customers\Core\Models\CustomerOpportunity;
use Siren\Customers\Core\Models\CustomerReference;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Opportunities\Core\Models\Opportunity;

/**
 * Works out everything one request reaches, from the identifiers a store
 * knows the shopper by and the shopper's email.
 *
 * Each identifier leads to the opportunities its mapping rows point at, and
 * an email to the customers whose identities hold its keyed hash. From there
 * it follows what belongs to the same person, round by round:
 *
 * - an opportunity's customer, and a customer's opportunities,
 * - every customer merged into one of them, and the one each was merged into,
 *   because one person's data is spread across a merged set,
 * - the shopper's identifiers on the opportunities, and the store ids on the
 *   customers' identities, which lead to more opportunities.
 *
 * Only identifiers of the shopper are followed: a WordPress user, and a
 * store's customer id. A collaborator link names the collaborator, not the
 * shopper, so it is never followed.
 *
 * It reads only Siren's own rows, never the store.
 */
class CustomerSubjectResolver
{
    /** How many rounds are followed, so a bad row can never loop. */
    public const MAX_ROUNDS = 5;

    /** The most opportunities one request reaches. A shopper never has this many. */
    public const MAX_OPPORTUNITIES = 500;

    /** The integration id of a WordPress account on a site. */
    public const WORDPRESS_INTEGRATION = 'wordpress';

    public function __construct(
        protected MappingDatastore $mappings,
        protected CustomerDatastore $customers,
        protected CustomerIdentityDatastore $identities,
        protected CustomerOpportunityDatastore $customerOpportunities
    ) {
    }

    /**
     * @param list<CustomerReference> $references
     * @param list<int> $opportunityIds
     * @param list<string> $emailHashes The shopper's email, hashed under each key.
     * @throws DatastoreErrorException
     */
    public function resolve(array $references, array $opportunityIds = [], array $emailHashes = []): CustomerDataSubject
    {
        $subject = new CustomerDataSubject($references, $opportunityIds);

        foreach ($this->customersWithEmail($emailHashes) as $customerId) {
            $subject->addCustomerId($customerId);
        }

        $pending = $references;

        for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
            $before = $this->size($subject);

            foreach ($pending as $reference) {
                foreach ($this->opportunitiesOf($reference) as $opportunityId) {
                    $subject->addOpportunityId($opportunityId);
                }
            }

            foreach ($this->customersOn($subject->getOpportunityIds()) as $customerId) {
                $subject->addCustomerId($customerId);
            }

            foreach ($this->mergedSetOf($subject->getCustomerIds()) as $customerId) {
                $subject->addCustomerId($customerId);
            }

            foreach ($this->opportunitiesOfCustomers($subject->getCustomerIds()) as $opportunityId) {
                $subject->addOpportunityId($opportunityId);
            }

            $pending = [];
            $found = array_merge($this->identifiersOn($subject->getOpportunityIds()), $this->identifiersOfCustomers($subject->getCustomerIds()));

            foreach ($found as $reference) {
                $known = count($subject->getReferences());
                $subject->addReference($reference);

                if (count($subject->getReferences()) > $known) {
                    $pending[] = $reference;
                }
            }

            if ($this->size($subject) === $before && $pending === []) {
                break;
            }

            if (count($subject->getOpportunityIds()) >= self::MAX_OPPORTUNITIES) {
                break;
            }
        }

        return $subject;
    }

    /**
     * Whether a mapping type names the shopper: a WordPress user, or a
     * store's customer.
     */
    public static function namesShopper(string $type): bool
    {
        $base = strtolower(explode('@', $type, 2)[0]);

        return $base === 'user' || $base === 'wordpress_user' || str_ends_with($base, '_customer');
    }

    /**
     * The mapping type a store's customer identity goes by, so the sources
     * that keep store ids, such as held orders, find it.
     */
    public static function referenceTypeOf(CustomerIdentity $identity): string
    {
        $integration = strtolower($identity->getIntegration());
        $property = $identity->getPropertyId();

        if ($integration === self::WORDPRESS_INTEGRATION) {
            return $property > 0 ? 'wordpress_user@property:' . $property : 'user';
        }

        return $integration . '_customer' . ($property > 0 ? '@property:' . $property : '');
    }

    protected function size(CustomerDataSubject $subject): int
    {
        return count($subject->getOpportunityIds()) + count($subject->getCustomerIds()) + count($subject->getReferences());
    }

    /**
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function opportunitiesOf(CustomerReference $reference): array
    {
        /** @var list<Mapping> $rows */
        $rows = $this->mappings->andWhere([
            ['column' => 'localType', 'operator' => '=', 'value' => Opportunity::MAPPING_LOCAL_TYPE],
            ['column' => 'externalType', 'operator' => '=', 'value' => $reference->getType()],
            ['column' => 'externalId', 'operator' => '=', 'value' => $reference->getId()],
        ], self::MAX_OPPORTUNITIES);

        return array_map(static fn(Mapping $row): int => $row->getLocalId(), $rows);
    }

    /**
     * The shopper's identifiers that these opportunities carry.
     *
     * @param list<int> $opportunityIds
     * @return list<CustomerReference>
     * @throws DatastoreErrorException
     */
    protected function identifiersOn(array $opportunityIds): array
    {
        $references = [];

        foreach (array_chunk($opportunityIds, 100) as $chunk) {
            /** @var list<Mapping> $rows */
            $rows = $this->mappings->andWhere([
                ['column' => 'localType', 'operator' => '=', 'value' => Opportunity::MAPPING_LOCAL_TYPE],
                ['column' => 'localId', 'operator' => 'IN', 'value' => $chunk],
            ]);

            foreach ($rows as $row) {
                $id = (string) $row->getExternalId();

                if (self::namesShopper($row->getExternalType()) && $id !== '') {
                    $references[] = new CustomerReference($row->getExternalType(), $id);
                }
            }
        }

        return $references;
    }

    /**
     * @param list<string> $emailHashes
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function customersWithEmail(array $emailHashes): array
    {
        $emailHashes = array_values(array_filter($emailHashes, static fn(string $hash): bool => $hash !== ''));

        if ($emailHashes === []) {
            return [];
        }

        /** @var list<CustomerIdentity> $identities */
        $identities = $this->identities->andWhere([
            ['column' => 'emailHash', 'operator' => 'IN', 'value' => $emailHashes],
        ], self::MAX_OPPORTUNITIES);

        return array_map(static fn(CustomerIdentity $identity): int => $identity->getCustomerId(), $identities);
    }

    /**
     * @param list<int> $opportunityIds
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function customersOn(array $opportunityIds): array
    {
        $customerIds = [];

        foreach (array_chunk($opportunityIds, 100) as $chunk) {
            /** @var list<CustomerOpportunity> $links */
            $links = $this->customerOpportunities->andWhere([
                ['column' => 'opportunityId', 'operator' => 'IN', 'value' => $chunk],
            ]);

            foreach ($links as $link) {
                $customerIds[] = $link->getCustomerId();
            }
        }

        return $customerIds;
    }

    /**
     * Every customer merged into one of these, and the one each was merged into.
     *
     * @param list<int> $customerIds
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function mergedSetOf(array $customerIds): array
    {
        $found = [];

        foreach (array_chunk($customerIds, 100) as $chunk) {
            /** @var list<Customer> $merged */
            $merged = $this->customers->andWhere([
                ['column' => 'mergedIntoId', 'operator' => 'IN', 'value' => $chunk],
            ]);

            foreach ($merged as $customer) {
                $found[] = $customer->getId();
            }

            /** @var list<Customer> $own */
            $own = $this->customers->andWhere([
                ['column' => 'id', 'operator' => 'IN', 'value' => $chunk],
            ]);

            foreach ($own as $customer) {
                if ($customer->getMergedIntoId() !== null) {
                    $found[] = $customer->getMergedIntoId();
                }
            }
        }

        return $found;
    }

    /**
     * @param list<int> $customerIds
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function opportunitiesOfCustomers(array $customerIds): array
    {
        $opportunityIds = [];

        foreach (array_chunk($customerIds, 100) as $chunk) {
            /** @var list<CustomerOpportunity> $links */
            $links = $this->customerOpportunities->andWhere([
                ['column' => 'customerId', 'operator' => 'IN', 'value' => $chunk],
            ]);

            foreach ($links as $link) {
                $opportunityIds[] = $link->getOpportunityId();
            }
        }

        return $opportunityIds;
    }

    /**
     * The store ids on these customers' identities, as the sources that keep
     * store ids name them.
     *
     * @param list<int> $customerIds
     * @return list<CustomerReference>
     * @throws DatastoreErrorException
     */
    protected function identifiersOfCustomers(array $customerIds): array
    {
        $references = [];

        foreach (array_chunk($customerIds, 100) as $chunk) {
            /** @var list<CustomerIdentity> $identities */
            $identities = $this->identities->andWhere([
                ['column' => 'customerId', 'operator' => 'IN', 'value' => $chunk],
            ]);

            foreach ($identities as $identity) {
                if ($identity->getPlatformId() !== null) {
                    $references[] = new CustomerReference(self::referenceTypeOf($identity), $identity->getPlatformId());
                }
            }
        }

        return $references;
    }
}
