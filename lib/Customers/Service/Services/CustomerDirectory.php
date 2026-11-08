<?php

namespace Siren\Customers\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Customers\Core\Datastores\Customer\Interfaces\CustomerDatastore;
use Siren\Customers\Core\Datastores\CustomerCollaborator\Interfaces\CustomerCollaboratorDatastore;
use Siren\Customers\Core\Datastores\CustomerIdentity\Interfaces\CustomerIdentityDatastore;
use Siren\Customers\Core\Datastores\CustomerOpportunity\Interfaces\CustomerOpportunityDatastore;
use Siren\Customers\Core\Datastores\CustomerTransaction\Interfaces\CustomerTransactionDatastore;
use Siren\Customers\Core\Kinds\CustomerRecordKind;
use Siren\Customers\Core\Models\Customer;
use Siren\Customers\Core\Models\CustomerCollaborator;
use Siren\Customers\Core\Models\CustomerIdentity;
use Siren\Customers\Core\Models\CustomerOpportunity;
use Siren\Customers\Core\Models\CustomerTransaction;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\StoreRecords\Core\Interfaces\ReachableProperties;
use Siren\StoreRecords\Core\Models\MergeSuggestion;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Finds customers for the merchant's Customers screen, and a customer's
 * sales for its page.
 *
 * Merged customers are pointers to the kept one, so they are never listed.
 * A search finds a customer by its Siren id, a store id, or an exact email,
 * which is hashed under every key the org holds before it is looked up.
 * Filters narrow to one store, one integration, linked or not linked, one
 * collaborator's customers, one sale's customer, or customers with an open
 * suggestion.
 */
class CustomerDirectory
{
    /** The most customers one filter narrows to before paging. */
    public const MAX_MATCHES = 5000;

    public function __construct(
        protected CustomerDatastore $customers,
        protected CustomerIdentityDatastore $identities,
        protected CustomerCollaboratorDatastore $links,
        protected CustomerOpportunityDatastore $opportunities,
        protected CustomerTransactionDatastore $customerTransactions,
        protected CustomerRecordKind $kind,
        protected CustomerEmailHasher $hasher,
        protected ReachableProperties $reachable,
        protected EngagementDatastore $engagements,
        protected ConversionDatastore $conversions,
        protected TransactionDatastore $transactions
    ) {
    }

    /**
     * @param array{search?: string, propertyId?: int|null, integration?: string|null, linked?: bool|null, collaboratorId?: int|null, transactionId?: int|null, matches?: bool} $filters
     * @param int<1, max> $page
     * @param int<1, max> $perPage
     * @return array{customers: list<Customer>, total: int}
     * @throws DatastoreErrorException
     */
    public function list(array $filters, int $page, int $perPage): array
    {
        $ids = null;

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $ids = $this->searchIds($search);
        }

        if (($filters['propertyId'] ?? null) !== null || ($filters['integration'] ?? null) !== null) {
            $conditions = [['column' => 'deleted', 'operator' => '=', 'value' => 0]];

            if (($filters['propertyId'] ?? null) !== null) {
                $conditions[] = ['column' => 'propertyId', 'operator' => '=', 'value' => (int) $filters['propertyId']];
            }

            if (($filters['integration'] ?? null) !== null) {
                $conditions[] = ['column' => 'integration', 'operator' => '=', 'value' => (string) $filters['integration']];
            }

            $ids = self::intersect($ids, $this->customerIdsOf(Rows::of($this->identities->andWhere($conditions, self::MAX_MATCHES), CustomerIdentity::class)));
        }

        if (($filters['collaboratorId'] ?? null) !== null) {
            $ids = self::intersect($ids, $this->linkedIds((int) $filters['collaboratorId']));
        }

        if (($filters['transactionId'] ?? null) !== null) {
            $ids = self::intersect($ids, $this->customersOfSale((int) $filters['transactionId']));
        }

        if (($filters['matches'] ?? false) === true) {
            $ids = self::intersect($ids, $this->suggestedIds());
        }

        $reachable = $this->reachableIds();
        if ($reachable !== null) {
            $ids = self::intersect($ids, $reachable);
        }

        $conditions = [['column' => 'mergedIntoId', 'operator' => 'IS NULL', 'value' => null]];

        if (($filters['linked'] ?? null) !== null) {
            $linked = $this->linkedIds(null);

            if ($filters['linked'] === true) {
                $ids = self::intersect($ids, $linked);
            } elseif ($linked !== []) {
                $conditions[] = ['column' => 'id', 'operator' => 'NOT IN', 'value' => $linked];
            }
        }

        if ($ids !== null) {
            if ($ids === []) {
                return ['customers' => [], 'total' => 0];
            }

            $conditions[] = ['column' => 'id', 'operator' => 'IN', 'value' => $ids];
        }

        $total = $this->customers->countAndWhere($conditions);
        $offset = ($page - 1) * $perPage;
        $rows = Rows::of($this->customers->andWhere($conditions, $perPage, $offset > 0 ? $offset : null, 'lastSeenAt', 'DESC'), Customer::class);

        return ['customers' => $rows, 'total' => $total];
    }

    /**
     * The customers a member may see, or null when they see all. A member
     * limited to some Properties sees a customer only when every identity of
     * it is at a store they reach.
     *
     * @return list<int>|null
     * @throws DatastoreErrorException
     */
    public function reachableIds(): ?array
    {
        $reachable = $this->reachable->getReachablePropertyIds();

        if ($reachable === null) {
            return null;
        }

        if ($reachable === []) {
            return [];
        }

        $inside = $this->customerIdsOf(Rows::of($this->identities->andWhere([
            ['column' => 'propertyId', 'operator' => 'IN', 'value' => $reachable],
            ['column' => 'deleted', 'operator' => '=', 'value' => 0],
        ], self::MAX_MATCHES), CustomerIdentity::class));

        if ($inside === []) {
            return [];
        }

        $outside = $this->customerIdsOf(Rows::of($this->identities->andWhere([
            ['column' => 'customerId', 'operator' => 'IN', 'value' => $inside],
            ['column' => 'propertyId', 'operator' => 'NOT IN', 'value' => $reachable],
            ['column' => 'deleted', 'operator' => '=', 'value' => 0],
        ], self::MAX_MATCHES), CustomerIdentity::class));

        return array_values(array_diff($inside, $outside));
    }

    /**
     * The customer on a sale: the one the store named on it, or else the one
     * who holds its opportunity, since a store that names no one on the sale
     * may still have named the visitor. A customer's own page counts a sale the
     * same way.
     *
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function customersOfSale(int $transactionId): array
    {
        $named = Rows::of($this->customerTransactions->andWhere([['column' => 'transactionId', 'operator' => '=', 'value' => $transactionId]], self::MAX_MATCHES), CustomerTransaction::class);

        if ($named !== []) {
            return array_values(array_unique(array_map(static fn (CustomerTransaction $link): int => $link->getCustomerId(), $named)));
        }

        try {
            /** @var Transaction $transaction */
            $transaction = $this->transactions->find($transactionId);
        } catch (RecordNotFoundException) {
            return [];
        }

        if ($transaction->getOpportunityId() === null) {
            return [];
        }

        return array_values(array_unique(array_map(
            static fn (CustomerOpportunity $link): int => $link->getCustomerId(),
            Rows::of($this->opportunities->andWhere([['column' => 'opportunityId', 'operator' => '=', 'value' => $transaction->getOpportunityId()]], self::MAX_MATCHES), CustomerOpportunity::class)
        )));
    }

    /**
     * The sales Siren credited from a customer's activity, newest first.
     *
     * @return list<Transaction>
     * @throws DatastoreErrorException
     */
    public function salesOf(int $customerId, int $limit = 50): array
    {
        $transactionIds = array_map(
            static fn (CustomerTransaction $link): int => $link->getTransactionId(),
            Rows::of($this->customerTransactions->andWhere([['column' => 'customerId', 'operator' => '=', 'value' => $customerId]], 500), CustomerTransaction::class)
        );

        $opportunityIds = array_map(
            static fn (CustomerOpportunity $link): int => $link->getOpportunityId(),
            Rows::of($this->opportunities->andWhere([['column' => 'customerId', 'operator' => '=', 'value' => $customerId]], 500), CustomerOpportunity::class)
        );

        foreach (array_chunk($opportunityIds, 100) as $chunk) {
            $engagementIds = array_map(
                static fn (Engagement $engagement): int => $engagement->getId(),
                Rows::of($this->engagements->andWhere([['column' => 'opportunityId', 'operator' => 'IN', 'value' => $chunk]], 1000), Engagement::class)
            );

            foreach (array_chunk($engagementIds, 100) as $engagementChunk) {
                foreach (Rows::of($this->conversions->andWhere([['column' => 'engagementId', 'operator' => 'IN', 'value' => $engagementChunk]], 1000), Conversion::class) as $conversion) {
                    if ($conversion->getTransactionId() !== null && $conversion->getTransactionId() > 0) {
                        $transactionIds[] = $conversion->getTransactionId();
                    }
                }
            }
        }

        $transactionIds = array_values(array_unique($transactionIds));

        if ($transactionIds === []) {
            return [];
        }

        return Rows::of($this->transactions->andWhere([['column' => 'id', 'operator' => 'IN', 'value' => array_slice($transactionIds, 0, 500)]], max(1, $limit), null, 'id', 'DESC'), Transaction::class);
    }

    /**
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function searchIds(string $search): array
    {
        $ids = [];
        $id = ltrim($search, '#');

        if (ctype_digit($id) && (int) $id > 0) {
            $ids[] = (int) $id;
        }

        $byStoreId = Rows::of($this->identities->andWhere([['column' => 'platformId', 'operator' => '=', 'value' => $search]], 100), CustomerIdentity::class);
        $ids = [...$ids, ...$this->customerIdsOf($byStoreId)];

        if (str_contains($search, '@')) {
            $hashes = $this->hasher->lookupHashes($search);

            if ($hashes !== []) {
                $ids = [...$ids, ...$this->customerIdsOf(Rows::of($this->identities->andWhere([['column' => 'emailHash', 'operator' => 'IN', 'value' => $hashes]], 100), CustomerIdentity::class))];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function linkedIds(?int $collaboratorId): array
    {
        $conditions = $collaboratorId === null ? [] : [['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId]];

        return array_values(array_unique(array_map(
            static fn (CustomerCollaborator $link): int => $link->getCustomerId(),
            Rows::of($this->links->andWhere($conditions, self::MAX_MATCHES), CustomerCollaborator::class)
        )));
    }

    /**
     * @return list<int>
     * @throws DatastoreErrorException
     */
    protected function suggestedIds(): array
    {
        $ids = [];

        foreach (Rows::of($this->kind->getSuggestions()->andWhere([['column' => 'state', 'operator' => '=', 'value' => MergeSuggestion::STATE_OPEN]], self::MAX_MATCHES), MergeSuggestion::class) as $row) {
            $ids[] = $row->getRecordId();
            $ids[] = $row->getOtherRecordId();
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param list<CustomerIdentity> $identities
     * @return list<int>
     */
    protected function customerIdsOf(array $identities): array
    {
        return array_values(array_unique(array_map(static fn (CustomerIdentity $identity): int => $identity->getCustomerId(), $identities)));
    }

    /**
     * @param list<int>|null $ids
     * @param list<int> $more
     * @return list<int>
     */
    protected static function intersect(?array $ids, array $more): array
    {
        return $ids === null ? $more : array_values(array_intersect($ids, $more));
    }
}
