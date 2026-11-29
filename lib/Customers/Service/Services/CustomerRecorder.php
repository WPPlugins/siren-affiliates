<?php

namespace Siren\Customers\Service\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Commerce\Models\CustomerFact;
use Siren\Core\Services\OccurredAtContext;
use Siren\Customers\Core\Datastores\Customer\Interfaces\CustomerDatastore;
use Siren\Customers\Core\Datastores\CustomerOpportunity\Interfaces\CustomerOpportunityDatastore;
use Siren\Customers\Core\Datastores\CustomerTransaction\Interfaces\CustomerTransactionDatastore;
use Siren\Customers\Core\Kinds\CustomerRecordKind;
use Siren\Customers\Core\Models\Customer;
use Siren\Customers\Core\Models\CustomerIdentity;
use Siren\Customers\Core\Models\CustomerOpportunity;
use Siren\Customers\Core\Models\CustomerTransaction;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\StoreRecords\Core\Interfaces\StoreIdentity;
use Siren\StoreRecords\Core\Models\StoreFact;
use Siren\StoreRecords\Core\Exceptions\LiveMatchTakenException;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Core\Support\StoreIdentityFields as Fields;
use Siren\StoreRecords\Service\Services\StoreIdentityService;

/**
 * Writes what a store reported about a customer into Siren's customer
 * records, through the shared identity service.
 *
 * Siren keeps a customer only for a shopper who touches its data. Every
 * sale is Siren data, so the customer a sale names is kept, with or without
 * an opportunity, and linked to the sale (see {@see recordSale()}). A
 * shopper identified in a tracked session, such as a sign-in or a checkout
 * on an opportunity, becomes a customer and is linked to that opportunity.
 * A store's change or deletion only reaches a customer Siren already keeps.
 * Nothing else creates a customer, so the store's whole customer list is
 * never copied into Siren.
 *
 * An opportunity that already belongs to another customer is left with that
 * customer. Siren never decides that two customers are one person.
 */
class CustomerRecorder
{
    public function __construct(
        protected StoreIdentityService $identities,
        protected CustomerRecordKind $kind,
        protected CustomerDatastore $customers,
        protected CustomerOpportunityDatastore $customerOpportunities,
        protected OpportunityDatastore $opportunities,
        protected PropertyContextProvider $properties,
        protected DateFormatterService $dates,
        protected EngagementDatastore $engagements,
        protected CustomerTransactionDatastore $customerTransactions,
        protected CustomerLinkService $links
    ) {
    }

    /**
     * The customer a recorded sale names. Creates the customer when there is
     * none, links the sale to them, and links the sale's opportunity to them
     * when the sale has one.
     *
     * A sale is Siren data whether or not a collaborator referred it, so the
     * customer is kept either way. The opportunity is linked only when no
     * other customer holds it.
     *
     * A fact that carries the store's two account facts
     * ({@see CustomerFact::carriesAccountFacts()}), as a sale a store
     * forwards to Siren Cloud does, writes them onto the identity the sale
     * named, "can't tell" included, when either differs from the one kept.
     *
     * @param int $transactionId The sale's transaction.
     * @param int|null $opportunityId The sale's opportunity, or null when it has none.
     * @param DateTime|null $seenAt When the shopper was seen, for a sale recorded
     *        after the fact, such as one brought over from before customer
     *        records. Now when null.
     * @return int|null The customer, or null when the fact names no one.
     * @throws DatastoreErrorException
     */
    public function recordSale(CustomerFact $fact, int $transactionId, ?int $opportunityId, ?DateTime $seenAt = null): ?int
    {
        if (!$fact->namesSomeone()) {
            return null;
        }

        $storeFact = $this->storeFact($fact, false, $seenAt);
        $this->adoptPlaceholder($storeFact, $this->liveOpportunity($opportunityId));
        $identity = $this->identities->record($this->kind, $storeFact)->identity;

        if (!$identity instanceof StoreIdentity) {
            return null;
        }

        $customerId = $identity->getRecordId();
        $this->keepAccountFacts($fact, $identity);
        $this->linkTransaction($customerId, $transactionId, $identity->getId());

        $opportunityId = $this->liveOpportunity($opportunityId);

        if ($opportunityId !== null) {
            $this->link($customerId, $opportunityId, $identity->getId());
        }

        $this->touch($customerId, $seenAt);

        return $customerId;
    }

    /**
     * A shopper the store saw on an opportunity. Creates their customer when
     * there is none, and links the opportunity.
     *
     * A sale always keeps the customer, because the sale is Siren data. A
     * sign-in or registration keeps a new customer only when the visit was
     * referred, so the opportunity has an engagement. Every visitor has an
     * opportunity, and an unreferred sign-in touches nothing of Siren's. A
     * customer Siren already keeps is linked to the opportunity either way.
     *
     * @param bool $onSale Whether a sale named the shopper.
     * @return int|null The customer, or null when the fact names no one, no opportunity, or no Siren data.
     * @throws DatastoreErrorException
     */
    public function identified(CustomerFact $fact, bool $onSale = false): ?int
    {
        $opportunityId = $this->liveOpportunity($fact->getOpportunityId());

        if (!$fact->namesSomeone() || $opportunityId === null) {
            return null;
        }

        $storeFact = $this->storeFact($fact, false);

        if (!$onSale && !$this->referred($opportunityId) && $this->identities->find($this->kind, $storeFact) === null) {
            return null;
        }

        $this->adoptPlaceholder($storeFact, $opportunityId);
        $outcome = $this->identities->record($this->kind, $storeFact);
        $identity = $outcome->identity;

        if (!$identity instanceof StoreIdentity) {
            return null;
        }

        $customerId = $identity->getRecordId();
        if ($this->link($customerId, $opportunityId, $identity->getId())) {
            $this->links->syncLegacy($customerId);
        }
        $this->touch($customerId);

        return $customerId;
    }

    /**
     * Links an opportunity opened for a sale, such as one a merchant credits
     * to a collaborator by hand, to the customer the sale names. Later sales
     * by that customer then find it.
     *
     * @return int|null The customer, or null when the sale names none.
     * @throws DatastoreErrorException
     */
    public function linkSaleOpportunity(int $transactionId, int $opportunityId): ?int
    {
        $links = Rows::of($this->customerTransactions->andWhere([
            ['column' => 'transactionId', 'operator' => '=', 'value' => $transactionId],
        ], 1), CustomerTransaction::class);

        if ($links === []) {
            return null;
        }

        $customerId = $links[0]->getCustomerId();
        $this->link($customerId, $opportunityId, $links[0]->getCustomerIdentityId());

        return $customerId;
    }

    /**
     * The store changed or deleted a customer. Only a customer Siren already
     * keeps changes.
     *
     * @return int|null The customer, or null when Siren keeps none for this fact.
     * @throws DatastoreErrorException
     */
    public function changed(CustomerFact $fact, bool $deleted): ?int
    {
        if (!$fact->namesSomeone()) {
            return null;
        }

        $storeFact = $this->storeFact($fact, $deleted);

        if ($this->identities->find($this->kind, $storeFact) === null) {
            return null;
        }

        $identity = $this->identities->record($this->kind, $storeFact)->identity;

        return $identity instanceof StoreIdentity ? $identity->getRecordId() : null;
    }

    /**
     * Keeps the store's two account facts on the identity a sale named, when
     * the fact carries them and either changed. They are written apart from
     * the identity service, which drops an empty value and passes over a
     * fact older than the identity, because each sale's facts, "can't tell"
     * included, replace the last ones.
     *
     * @throws DatastoreErrorException
     */
    protected function keepAccountFacts(CustomerFact $fact, StoreIdentity $identity): void
    {
        if (
            !$fact->carriesAccountFacts()
            || !$identity instanceof CustomerIdentity
            || ($identity->holdsAccount() === $fact->getHoldsAccount() && $identity->isStaff() === $fact->getIsStaff())
        ) {
            return;
        }

        $stored = static fn(?bool $answer): ?int => $answer === null ? null : (int) $answer;
        $this->kind->getIdentities()->update($identity->getId(), [
            CustomerIdentity::HOLDS_ACCOUNT_COLUMN => $stored($fact->getHoldsAccount()),
            CustomerIdentity::STAFF_COLUMN => $stored($fact->getIsStaff()),
        ]);
    }

    protected function storeFact(CustomerFact $fact, bool $deleted, ?DateTime $seenAt = null): StoreFact
    {
        return new StoreFact(
            $fact->getPropertyId() ?? $this->properties->getWritePropertyId() ?? 0,
            $fact->getIntegration(),
            $fact->getPlatformId(),
            [
                'emailHash' => $fact->getEmailHash(),
                'emailKeyId' => $fact->getEmailKeyId(),
                'name' => $fact->getName(),
                'lastSeenAt' => $this->dates->getDateStringOrNull($seenAt ?? OccurredAtContext::recordNow()),
            ],
            $deleted,
            $fact->getChangedAt()
        );
    }

    /**
     * Gives the shopper's first identity to the customer that holds their
     * opportunity when that customer has no identity at all.
     *
     * Such a customer is a placeholder: a binding of a guest Siren knew
     * nothing else about made it, so a lifetime link has a customer to hang
     * on (see {@see LegacyCustomerMirror}). The shopper a store now names on
     * that opportunity is that guest, so they become that customer, with its
     * link, instead of a second customer for the same person. A shopper Siren
     * already knows keeps their own customer, and a customer that has any
     * identity is never given another this way.
     *
     * @throws DatastoreErrorException
     */
    protected function adoptPlaceholder(StoreFact $fact, ?int $opportunityId): void
    {
        if ($opportunityId === null || $this->identities->find($this->kind, $fact) !== null) {
            return;
        }

        $held = Rows::of($this->customerOpportunities->andWhere([
            ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
        ], 1), CustomerOpportunity::class);

        if ($held === []) {
            return;
        }

        $customerId = $held[0]->getCustomerId();
        $identities = $this->kind->getIdentities();

        if ($identities->countAndWhere([['column' => 'customerId', 'operator' => '=', 'value' => $customerId]]) > 0) {
            return;
        }

        try {
            $identities->create([
                ...$this->kind->identityValues($fact),
                'customerId' => $customerId,
                Fields::PROPERTY_ID => $fact->getPropertyId(),
                Fields::INTEGRATION => $fact->getIntegration(),
                Fields::PLATFORM_ID => $fact->getPlatformId(),
                Fields::DELETED => 0,
                Fields::DATE_MODIFIED => $this->dates->getDateStringOrNull($fact->getChangedAt()),
            ]);
        } catch (DuplicateEntryException | LiveMatchTakenException $e) {
            // Another request recorded the shopper first. They keep that customer.
        }
    }

    /**
     * The opportunity, unless it is gone or its shopper's data was erased.
     *
     * @throws DatastoreErrorException
     */
    protected function liveOpportunity(?int $opportunityId): ?int
    {
        if ($opportunityId === null) {
            return null;
        }

        try {
            $opportunity = $this->opportunities->find($opportunityId);
        } catch (RecordNotFoundException $e) {
            return null;
        }

        return $opportunity instanceof Opportunity && !$opportunity->isErased() ? $opportunityId : null;
    }

    /**
     * Whether a collaborator was engaged on the opportunity, so the visit was referred.
     *
     * @throws DatastoreErrorException
     */
    protected function referred(int $opportunityId): bool
    {
        return $this->engagements->countAndWhere([['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId]]) > 0;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function link(int $customerId, int $opportunityId, ?int $identityId): bool
    {
        $existing = Rows::of($this->customerOpportunities->andWhere([
            ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
        ], 1), CustomerOpportunity::class);

        if ($existing !== []) {
            // Linked already, to this customer or to another, which keeps it.
            return $existing[0]->getCustomerId() === $customerId;
        }

        try {
            $this->customerOpportunities->create([
                'customerId' => $customerId,
                'opportunityId' => $opportunityId,
                'customerIdentityId' => $identityId,
            ]);
        } catch (DuplicateEntryException $e) {
            // Another request linked it first.
            return false;
        }

        return true;
    }

    /**
     * Links the sale to its customer. A sale has one customer, so a sale
     * already linked keeps the customer it has.
     *
     * @throws DatastoreErrorException
     */
    protected function linkTransaction(int $customerId, int $transactionId, int $identityId): void
    {
        try {
            $this->customerTransactions->create([
                'transactionId' => $transactionId,
                'customerId' => $customerId,
                'customerIdentityId' => $identityId,
            ]);
        } catch (DuplicateEntryException $e) {
            // Linked already, by an earlier delivery of the same sale.
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function touch(int $customerId, ?DateTime $seenAt = null): void
    {
        if ($seenAt !== null) {
            // A sale from before customer records never makes a customer
            // look seen later than it was.
            $customer = $this->customers->find($customerId);
            $last = $customer instanceof Customer ? $customer->getLastSeenAt() : null;

            if ($last !== null && $last >= $seenAt) {
                return;
            }
        }

        $this->customers->update($customerId, ['lastSeenAt' => $this->dates->getDateStringOrNull($seenAt ?? OccurredAtContext::recordNow())]);
    }
}
