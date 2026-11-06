<?php

namespace Siren\Customers\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Customers\Core\Datastores\Customer\Interfaces\CustomerDatastore;
use Siren\Customers\Core\Datastores\CustomerCollaborator\Interfaces\CustomerCollaboratorDatastore;
use Siren\Customers\Core\Datastores\CustomerIdentity\Interfaces\CustomerIdentityDatastore;
use Siren\Customers\Core\Datastores\CustomerMergeSuggestion\Interfaces\CustomerMergeSuggestionDatastore;
use Siren\Customers\Core\Datastores\CustomerOpportunity\Interfaces\CustomerOpportunityDatastore;
use Siren\Customers\Core\Datastores\CustomerTransaction\Interfaces\CustomerTransactionDatastore;
use Siren\Customers\Core\Models\Customer;
use Siren\Customers\Core\Models\CustomerIdentity;
use Siren\Customers\Core\Models\CustomerOpportunity;
use Siren\Customers\Core\Models\CustomerTransaction;
use Siren\StoreRecords\Core\Support\Rows;

/**
 * Takes apart the customers that the first customer import, and the live
 * copy of the older rows, made from several people, and builds them again
 * from the older mapping rows.
 *
 * Those versions gave an opportunity's customer every account on the
 * opportunity, though one browser can carry several accounts, such as a
 * merchant's own while they switch into other accounts. Such a customer
 * holds more than one account at one store and integration, which one
 * person never does, so that is how this finds them.
 *
 * For each one it:
 *
 * 1. Keeps the customer for one account: the first one the older rows name
 *    on its earliest opportunity, which is the account the corrected import
 *    gives that opportunity. Its activity, merges and id stay with it.
 * 2. Moves every other account at that store to a customer of its own, with
 *    the identity row as it was, so its email hash, name and last-seen time
 *    stay.
 * 3. Builds the customer's opportunities and collaborator links again from
 *    the mapping rows through {@see LegacyCustomerMirror::importOpportunity()},
 *    so each opportunity belongs to the first account on it and each binding
 *    links that opportunity's customer.
 * 4. Gives back to its account's customer an opportunity no mapping row names
 *    a customer for, such as one a sign-in linked, and every sale.
 * 5. Keeps on the customer any collaborator link the rows don't carry, such
 *    as one the merchant made on the Customers screen, so no link is lost.
 *
 * It never writes a mapping row. A customer that holds one account per store
 * is left as it is, so running it again changes nothing.
 */
class CustomerRecordRepair
{
    protected const PAGE_SIZE = 500;

    public function __construct(
        protected CustomerDatastore $customers,
        protected CustomerIdentityDatastore $identities,
        protected CustomerOpportunityDatastore $customerOpportunities,
        protected CustomerTransactionDatastore $customerTransactions,
        protected CustomerCollaboratorDatastore $links,
        protected CustomerMergeSuggestionDatastore $suggestions,
        protected CustomerLinkService $linkService,
        protected LegacyCustomerMappingPages $pages,
        protected LegacyCustomerMirror $mirror
    ) {
    }

    /**
     * @return array{customers: int, accounts: int, opportunities: int}
     * @throws DatastoreErrorException
     */
    public function run(): array
    {
        $counts = ['customers' => 0, 'accounts' => 0, 'opportunities' => 0];

        foreach ($this->mixedCustomers() as $customerId) {
            [$accounts, $opportunities] = $this->rebuild($customerId);
            $counts['customers']++;
            $counts['accounts'] += $accounts;
            $counts['opportunities'] += $opportunities;
        }

        return $counts;
    }

    /**
     * The customers that hold more than one account at one store and
     * integration.
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    public function mixedCustomers(): array
    {
        $accounts = [];
        $cursor = 0;

        do {
            $page = Rows::of($this->identities->andWhere([
                ['column' => 'id', 'operator' => '>', 'value' => $cursor],
                ['column' => 'platformId', 'operator' => 'IS NOT NULL', 'value' => null],
            ], self::PAGE_SIZE, null, 'id', 'ASC'), CustomerIdentity::class);

            foreach ($page as $identity) {
                $accounts[$identity->getCustomerId()][self::storeOf($identity)][(string) $identity->getPlatformId()] = true;
                $cursor = $identity->getId();
            }
        } while (count($page) >= self::PAGE_SIZE);

        $mixed = [];

        foreach ($accounts as $customerId => $stores) {
            foreach ($stores as $ids) {
                if (count($ids) > 1) {
                    $mixed[] = (int) $customerId;
                    break;
                }
            }
        }

        sort($mixed);

        return $mixed;
    }

    /**
     * @return array{0: int, 1: int} The accounts moved off the customer, and its opportunities built again.
     * @throws DatastoreErrorException
     */
    protected function rebuild(int $customerId): array
    {
        $byCustomer = [['column' => 'customerId', 'operator' => '=', 'value' => $customerId]];
        $identities = Rows::of($this->identities->andWhere($byCustomer, null, null, 'id', 'ASC'), CustomerIdentity::class);
        $opportunityLinks = Rows::of($this->customerOpportunities->andWhere($byCustomer, null, null, 'opportunityId', 'ASC'), CustomerOpportunity::class);
        $sales = Rows::of($this->customerTransactions->andWhere($byCustomer), CustomerTransaction::class);
        $linked = $this->linkService->linksOf($customerId);

        $opportunityIds = array_values(array_unique(array_map(static fn (CustomerOpportunity $link): int => $link->getOpportunityId(), $opportunityLinks)));
        $moving = $this->accountsToMove($identities, $opportunityIds);

        // Each account that moves is its own customer, with its identity as it was.
        $holder = [];

        foreach ($identities as $identity) {
            $holder[$identity->getId()] = $customerId;
        }

        foreach ($moving as $identity) {
            /** @var Customer $customer */
            $customer = $this->customers->create(['lastSeenAt' => $identity->getLastSeenAt()?->format('Y-m-d H:i:s')]);
            $this->identities->update($identity->getId(), ['customerId' => $customer->getId()]);
            $holder[$identity->getId()] = $customer->getId();
        }

        // The customer's opportunities and links come again from the older rows.
        /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses) */
        $this->customerOpportunities->deleteWhere($byCustomer);
        /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses) */
        $this->links->deleteWhere($byCustomer);

        foreach ($opportunityIds as $opportunityId) {
            $rows = $this->pages->customerRowsOf($opportunityId);

            if ($rows !== []) {
                $this->mirror->importOpportunity($opportunityId, $rows);
            }
        }

        // An opportunity no row names a customer for goes back to the
        // account that linked it, or to the customer.
        foreach ($opportunityLinks as $link) {
            if ($this->mirror->customerOf($link->getOpportunityId()) !== null) {
                continue;
            }

            $identityId = $link->getCustomerIdentityId();

            try {
                $this->customerOpportunities->create([
                    'customerId' => $identityId === null ? $customerId : ($holder[$identityId] ?? $customerId),
                    'opportunityId' => $link->getOpportunityId(),
                    'customerIdentityId' => $identityId,
                ]);
            } catch (DuplicateEntryException $e) {
                // Linked again already.
            }
        }

        // A sale belongs to the account it named.
        foreach ($sales as $sale) {
            $identityId = $sale->getCustomerIdentityId();
            $owner = $identityId === null ? $customerId : ($holder[$identityId] ?? $customerId);

            if ($owner !== $customerId) {
                $this->customerTransactions->update($sale->getId(), ['customerId' => $owner]);
            }
        }

        // A link the rows don't carry stays on the customer.
        $carried = [];

        foreach ($opportunityIds as $opportunityId) {
            $owner = $this->mirror->customerOf($opportunityId);

            foreach ($owner === null ? [] : $this->linkService->linksOf($owner) as $collaboratorId) {
                $carried[$collaboratorId] = true;
            }
        }

        foreach ($linked as $collaboratorId) {
            if (isset($carried[$collaboratorId]) || in_array($collaboratorId, $this->linkService->linksOf($customerId), true)) {
                continue;
            }

            try {
                $this->links->create(['customerId' => $customerId, 'collaboratorId' => $collaboratorId]);
            } catch (DuplicateEntryException $e) {
                // Linked again already.
            }
        }

        // Suggestions made for the mixed customer were about several people.
        foreach (['recordId', 'otherRecordId'] as $column) {
            /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses) */
            $this->suggestions->deleteWhere([
                ['column' => $column, 'operator' => '=', 'value' => $customerId],
                ['column' => 'state', 'operator' => '=', 'value' => 'open'],
            ]);
        }

        return [count($moving), count($opportunityIds)];
    }

    /**
     * The accounts that leave the customer: at each store where it holds
     * more than one, all but one. At the store of the account the older rows
     * name first on the customer's earliest opportunity, that account stays,
     * so the opportunity stays with this customer as the corrected import
     * would give it. Elsewhere the earliest identity stays.
     *
     * @param list<CustomerIdentity> $identities Oldest first.
     * @param list<int> $opportunityIds Lowest first.
     * @return list<CustomerIdentity>
     * @throws DatastoreErrorException
     */
    protected function accountsToMove(array $identities, array $opportunityIds): array
    {
        $byStore = [];

        foreach ($identities as $identity) {
            if ($identity->getPlatformId() !== null) {
                $byStore[self::storeOf($identity)][] = $identity;
            }
        }

        $first = $this->firstAccount($identities, $opportunityIds);
        $moving = [];

        foreach ($byStore as $store => $accounts) {
            if (count($accounts) < 2) {
                continue;
            }

            $stays = $first !== null && self::storeOf($first) === $store ? $first : $accounts[0];

            foreach ($accounts as $account) {
                if ($account->getId() !== $stays->getId()) {
                    $moving[] = $account;
                }
            }
        }

        return $moving;
    }

    /**
     * The customer's account that the older rows name first on its earliest
     * opportunity that names one.
     *
     * @param list<CustomerIdentity> $identities
     * @param list<int> $opportunityIds
     * @throws DatastoreErrorException
     */
    protected function firstAccount(array $identities, array $opportunityIds): ?CustomerIdentity
    {
        $byKey = [];

        foreach ($identities as $identity) {
            if ($identity->getPlatformId() !== null) {
                $byKey[self::storeOf($identity) . "\0" . $identity->getPlatformId()] = $identity;
            }
        }

        foreach ($opportunityIds as $opportunityId) {
            foreach ($this->pages->customerRowsOf($opportunityId) as $row) {
                $storeId = LegacyCustomerMirror::storeIdOf($row);

                if ($storeId !== null && isset($byKey[$storeId[0] . "\0" . $storeId[1] . "\0" . $storeId[2]])) {
                    return $byKey[$storeId[0] . "\0" . $storeId[1] . "\0" . $storeId[2]];
                }
            }
        }

        return null;
    }

    protected static function storeOf(CustomerIdentity $identity): string
    {
        return $identity->getPropertyId() . "\0" . $identity->getIntegration();
    }
}
