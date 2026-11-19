<?php

namespace Siren\Customers\Core\Kinds;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Configs\Core\Datastores\Config\Interfaces\ConfigDatastore;
use Siren\Customers\Core\Datastores\Customer\Interfaces\CustomerDatastore;
use Siren\Customers\Core\Datastores\CustomerCollaborator\Interfaces\CustomerCollaboratorDatastore;
use Siren\Customers\Core\Datastores\CustomerIdentity\Interfaces\CustomerIdentityDatastore;
use Siren\Customers\Core\Datastores\CustomerMergeSuggestion\Interfaces\CustomerMergeSuggestionDatastore;
use Siren\Customers\Core\Datastores\CustomerOpportunity\Interfaces\CustomerOpportunityDatastore;
use Siren\Customers\Core\Datastores\CustomerTransaction\Interfaces\CustomerTransactionDatastore;
use Siren\Customers\Core\Events\CustomerIdentitySplit;
use Siren\Customers\Core\Events\CustomersMerged;
use Siren\Customers\Core\Models\Customer;
use Siren\Customers\Core\Models\CustomerCollaborator;
use Siren\Customers\Core\Models\CustomerIdentity;
use Siren\Customers\Core\Models\CustomerOpportunity;
use Siren\Customers\Core\Models\CustomerTransaction;
use Siren\Extensions\Core\Enums\Features;
use Siren\StoreRecords\Core\Abstracts\AbstractStoreRecordKind;
use Siren\StoreRecords\Core\Exceptions\MergeConflictException;
use Siren\StoreRecords\Core\Exceptions\MergeRefusedException;
use Siren\StoreRecords\Core\Interfaces\StoreIdentity;
use Siren\StoreRecords\Core\Interfaces\StoreRecord;
use Siren\StoreRecords\Core\Models\MatchCandidate;
use Siren\StoreRecords\Core\Models\MergeAnswers;
use Siren\StoreRecords\Core\Models\MergeConflict;
use Siren\StoreRecords\Core\Models\MergeResult;
use Siren\StoreRecords\Core\Models\SplitResult;
use Siren\StoreRecords\Core\Models\StoreFact;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;

/**
 * Customers as a kind of store record: what the shared identity, suggestion
 * and merge services need to know about them.
 *
 * - **Identities.** A WordPress account or a store customer is found by its
 *   store id. A guest has no store id, so it is found by its email hash
 *   among the store's other guests only. A guest and an account with the
 *   same email are two identities, and a suggestion.
 * - **No join by value.** A customer never takes a new identity through a
 *   wider identity or a deleted one. Siren never assumes two people are one.
 * - **Suggestions** come from the same email hash: at the same store always,
 *   and at another of the org's stores only after an org admin confirmed
 *   that the stores belong to one business. A hash many store customers
 *   share, such as `orders@company.com`, suggests nothing.
 * - **A merge** moves the opportunity links and sale links to the survivor.
 *   Opportunities are linked, never merged. When the customers are linked to
 *   different collaborators, the merchant picks which ones stay, and may keep
 *   several. Siren never picks for them.
 * - **A split** takes the identity's opportunities and sales to a new
 *   customer with no collaborator link.
 */
class CustomerRecordKind extends AbstractStoreRecordKind
{
    public const KIND = 'customer';

    /** A guest and an account, or two accounts, with one email at one store. */
    public const SIGNAL_SAME_EMAIL_SAME_STORE = 'same_email_same_store';
    public const STRENGTH_SAME_EMAIL_SAME_STORE = 20;

    /** One email at two of the org's stores, once an admin confirmed they are one business. */
    public const SIGNAL_SAME_EMAIL = 'same_email';
    public const STRENGTH_SAME_EMAIL = 15;

    /** The merge question: which collaborators stay linked. */
    public const CONFLICT_COLLABORATORS = 'collaboratorIds';

    /** More store customers than this on one email hash at one store means the address is shared, so it suggests nothing. */
    public const SHARED_EMAIL_LIMIT = 3;

    /** The setting that records an org admin's confirmation that its stores are one business. */
    public const CROSS_STORE_TYPE = 'customers';
    public const CROSS_STORE_SUBTYPE = 'matching';
    public const CROSS_STORE_KEY = 'crossStoreConfirmed';

    /** Why a merge across stores is refused before an admin confirms. */
    public const CROSS_STORE_REFUSAL = 'These customers are at different stores. An organization admin has to confirm that the stores are one business before their customers can be merged.';

    /** The most identities a customer's suggestions are looked up from. */
    protected const MAX_LOOKUP = 200;

    /** The identity columns a fact may set. */
    protected const IDENTITY_COLUMNS = ['emailHash', 'emailKeyId', 'name', 'lastSeenAt'];

    public function __construct(
        protected CustomerDatastore $customers,
        protected CustomerIdentityDatastore $identities,
        protected CustomerMergeSuggestionDatastore $suggestions,
        protected CustomerOpportunityDatastore $opportunities,
        protected CustomerCollaboratorDatastore $collaborators,
        protected CustomerTransactionDatastore $transactions,
        protected ConfigDatastore $configs
    ) {
    }

    public static function getKind(): string
    {
        return self::KIND;
    }

    public static function getFeature(): string
    {
        return Features::Customers;
    }

    public function getRecordIdColumn(): string
    {
        return 'customerId';
    }

    public function getRecords(): Datastore&DatastoreHasWhere&DatastoreHasCounts&DatastoreHasPrimaryKey
    {
        return $this->customers;
    }

    public function getIdentities(): Datastore&DatastoreHasWhere&DatastoreHasCounts&DatastoreHasPrimaryKey
    {
        return $this->identities;
    }

    public function getSuggestions(): Datastore&DatastoreHasWhere&DatastoreHasCounts&DatastoreHasPrimaryKey
    {
        return $this->suggestions;
    }

    /** @inheritDoc */
    public function getMatchColumns(): array
    {
        return CustomerIdentity::MATCH_COLUMNS;
    }

    /** @inheritDoc */
    public function identityValues(StoreFact $fact): array
    {
        return array_intersect_key($fact->getValues(), array_flip(self::IDENTITY_COLUMNS));
    }

    /** @inheritDoc */
    public function recordValues(StoreFact $fact, bool $isNew): array
    {
        // A customer holds no name. It only learns when it was last seen.
        return $isNew ? ['lastSeenAt' => $fact->getValue('lastSeenAt')] : [];
    }

    /** @inheritDoc */
    public function matchClauses(StoreFact $fact): array
    {
        $hash = $fact->getValue('emailHash');

        // An account is found by its store id alone. Only a guest is found
        // by its email.
        if ($fact->getPlatformId() !== null || $hash === null) {
            return [];
        }

        return [['column' => 'emailHash', 'operator' => '=', 'value' => $hash]];
    }

    public function matchesOnlyWithoutPlatformId(StoreFact $fact): bool
    {
        return true;
    }

    public function acceptsJoin(StoreRecord $record): bool
    {
        return false;
    }

    /** @inheritDoc */
    public function findMatchCandidates(StoreRecord $record): array
    {
        if (!$record instanceof Customer || $record->isMerged()) {
            return [];
        }

        $own = Rows::of($this->identities->andWhere([
            ['column' => 'customerId', 'operator' => '=', 'value' => $record->getId()],
            ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
        ], self::MAX_LOOKUP), CustomerIdentity::class);

        $stores = [];
        $hashes = [];

        foreach ($own as $identity) {
            $stores[self::storeKey($identity)] = true;

            if ($identity->hasEmail()) {
                $hashes[$identity->getEmailHash()] = true;
            }
        }

        if ($hashes === []) {
            return [];
        }

        $others = Rows::of($this->identities->andWhere([
            ['column' => 'emailHash', 'operator' => 'IN', 'value' => array_keys($hashes)],
            ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
            ['column' => 'customerId', 'operator' => '!=', 'value' => $record->getId()],
        ], self::MAX_LOOKUP), CustomerIdentity::class);

        $shared = $this->sharedHashes(array_keys($hashes));
        $crossStore = $this->crossStoreConfirmed();
        $candidates = [];

        foreach ($others as $other) {
            if (isset($shared[self::storeKey($other) . "\0" . $other->getEmailHash()])) {
                continue;
            }

            $sameStore = isset($stores[self::storeKey($other)]);

            if (!$sameStore && !$crossStore) {
                continue;
            }

            $candidate = $sameStore
                ? new MatchCandidate($other->getCustomerId(), self::SIGNAL_SAME_EMAIL_SAME_STORE, self::STRENGTH_SAME_EMAIL_SAME_STORE)
                : new MatchCandidate($other->getCustomerId(), self::SIGNAL_SAME_EMAIL, self::STRENGTH_SAME_EMAIL);

            $known = $candidates[$other->getCustomerId()] ?? null;

            if ($known === null || $known->strength < $candidate->strength) {
                $candidates[$other->getCustomerId()] = $candidate;
            }
        }

        $live = [];

        foreach ($candidates as $customerId => $candidate) {
            $customer = $this->customer($customerId);

            if ($customer !== null && !$customer->isMerged()) {
                $live[] = $candidate;
            }
        }

        return $live;
    }

    /**
     * Customers at different stores merge only once an org admin confirmed
     * that the stores are one business whose privacy notices cover it
     * (decision G4). Until then a merge stays within one store.
     *
     * @param list<StoreRecord> $merged
     * @throws MergeRefusedException
     */
    public function assertMergeable(StoreRecord $survivor, array $merged): void
    {
        if ($this->crossStoreConfirmed()) {
            return;
        }

        $ids = array_map(static fn(StoreRecord $customer): int => $customer->getId(), [$survivor, ...$merged]);
        $stores = [];

        foreach (Rows::of($this->identities->andWhere([
            ['column' => 'customerId', 'operator' => 'IN', 'value' => $ids],
            ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
        ]), CustomerIdentity::class) as $identity) {
            $stores[$identity->getPropertyId()] = true;
        }

        if (count($stores) > 1) {
            throw new MergeRefusedException(\esc_html(self::CROSS_STORE_REFUSAL));
        }
    }

    /** @inheritDoc */
    public function mergeConflicts(StoreRecord $survivor, array $merged): array
    {
        $linked = $this->collaboratorsOf([$survivor, ...$merged]);

        return count($linked) > 1 ? [new MergeConflict(self::CONFLICT_COLLABORATORS, $linked, true)] : [];
    }

    /** @inheritDoc */
    public function moveForMerge(StoreRecord $survivor, array $merged, MergeAnswers $answers): void
    {
        $mergedIds = array_map(static fn(StoreRecord $customer): int => $customer->getId(), $merged);
        $byMerged = [['column' => 'customerId', 'operator' => 'IN', 'value' => $mergedIds]];

        foreach (Rows::of($this->opportunities->andWhere($byMerged), CustomerOpportunity::class) as $link) {
            $this->opportunities->update($link->getId(), ['customerId' => $survivor->getId()]);
        }

        foreach (Rows::of($this->transactions->andWhere($byMerged), CustomerTransaction::class) as $link) {
            $this->transactions->update($link->getId(), ['customerId' => $survivor->getId()]);
        }

        $linked = $this->collaboratorsOf([$survivor, ...$merged]);
        $keep = $linked;

        if ($answers->has(self::CONFLICT_COLLABORATORS)) {
            $answer = $answers->get(self::CONFLICT_COLLABORATORS);
            $keep = array_values(array_map('intval', is_array($answer) ? $answer : [$answer]));

            if (array_diff($keep, $linked) !== []) {
                /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- structured data returned as JSON, never echoed as HTML. */ throw new MergeConflictException([new MergeConflict(self::CONFLICT_COLLABORATORS, $linked, true)]);
            }
        }

        /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses) */
        $this->collaborators->deleteWhere($byMerged);

        foreach (Rows::of($this->collaborators->andWhere([['column' => 'customerId', 'operator' => '=', 'value' => $survivor->getId()]]), CustomerCollaborator::class) as $link) {
            if (!in_array($link->getCollaboratorId(), $keep, true)) {
                $this->collaborators->delete($link->getId());
            }
        }

        $already = array_map(
            static fn(CustomerCollaborator $link): int => $link->getCollaboratorId(),
            Rows::of($this->collaborators->andWhere([['column' => 'customerId', 'operator' => '=', 'value' => $survivor->getId()]]), CustomerCollaborator::class)
        );

        foreach ($keep as $collaboratorId) {
            if (!in_array($collaboratorId, $already, true)) {
                $this->collaborators->create(['customerId' => $survivor->getId(), 'collaboratorId' => $collaboratorId]);
            }
        }
    }

    /** @inheritDoc */
    public function splitRecordValues(StoreIdentity $identity, StoreRecord $from): array
    {
        $seen = $identity instanceof CustomerIdentity ? $identity->getLastSeenAt() : null;

        return ['lastSeenAt' => $seen?->format('Y-m-d H:i:s')];
    }

    public function moveForSplit(StoreIdentity $identity, StoreRecord $from, StoreRecord $into): void
    {
        $through = [['column' => 'customerIdentityId', 'operator' => '=', 'value' => $identity->getId()]];

        foreach (Rows::of($this->opportunities->andWhere($through), CustomerOpportunity::class) as $link) {
            $this->opportunities->update($link->getId(), ['customerId' => $into->getId()]);
        }

        foreach (Rows::of($this->transactions->andWhere($through), CustomerTransaction::class) as $link) {
            $this->transactions->update($link->getId(), ['customerId' => $into->getId()]);
        }
    }

    public function mergedEvent(MergeResult $result): ?Event
    {
        $before = $this->collaboratorsOf([$result->survivorBefore, ...$result->merged]);
        $after = $this->collaboratorsOf([$result->survivor]);

        return new CustomersMerged($result, array_values(array_diff($before, $after)));
    }

    public function splitEvent(SplitResult $result): ?Event
    {
        return new CustomerIdentitySplit($result);
    }

    /**
     * Whether an org admin confirmed that the org's stores belong to one
     * business, so the same email at two stores may be suggested.
     */
    public function crossStoreConfirmed(): bool
    {
        return (string) $this->configs->getConfigValue(self::CROSS_STORE_TYPE, self::CROSS_STORE_SUBTYPE, self::CROSS_STORE_KEY, '') === '1';
    }

    /**
     * The collaborators linked to these customers, earliest link first.
     *
     * @param list<StoreRecord> $customers
     * @return list<int>
     */
    protected function collaboratorsOf(array $customers): array
    {
        $ids = array_map(static fn(StoreRecord $customer): int => $customer->getId(), $customers);
        $links = Rows::of($this->collaborators->andWhere([
            ['column' => 'customerId', 'operator' => 'IN', 'value' => $ids],
        ], null, null, 'dateCreated', 'ASC'), CustomerCollaborator::class);

        $collaborators = [];

        foreach ($links as $link) {
            $collaborators[$link->getCollaboratorId()] = true;
        }

        return array_keys($collaborators);
    }

    /**
     * The store and hash pairs that more than {@see SHARED_EMAIL_LIMIT}
     * store customers hold, keyed by store and hash.
     *
     * @param list<string> $hashes
     * @return array<string, true>
     */
    protected function sharedHashes(array $hashes): array
    {
        $holders = Rows::of($this->identities->andWhere([
            ['column' => 'emailHash', 'operator' => 'IN', 'value' => $hashes],
            ['column' => Fields::DELETED, 'operator' => '=', 'value' => 0],
            ['column' => Fields::PLATFORM_ID, 'operator' => 'IS NOT NULL', 'value' => null],
        ], self::MAX_LOOKUP), CustomerIdentity::class);

        $counts = [];

        foreach ($holders as $holder) {
            $key = self::storeKey($holder) . "\0" . $holder->getEmailHash();
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        $shared = [];

        foreach ($counts as $key => $count) {
            if ($count > self::SHARED_EMAIL_LIMIT) {
                $shared[$key] = true;
            }
        }

        return $shared;
    }

    protected function customer(int $customerId): ?Customer
    {
        try {
            $customer = $this->customers->find($customerId);
        } catch (RecordNotFoundException $e) {
            return null;
        }

        return $customer instanceof Customer ? $customer : null;
    }

    protected static function storeKey(CustomerIdentity $identity): string
    {
        return $identity->getPropertyId() . "\0" . $identity->getIntegration();
    }
}
