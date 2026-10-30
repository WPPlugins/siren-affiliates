<?php

namespace Siren\Customers\Service\Services;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Services\DateFormatterService;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Commerce\Models\CustomerFact;
use Siren\Customers\Core\Datastores\Customer\Interfaces\CustomerDatastore;
use Siren\Customers\Core\Datastores\CustomerOpportunity\Interfaces\CustomerOpportunityDatastore;
use Siren\Customers\Core\Kinds\CustomerRecordKind;
use Siren\Customers\Core\Models\CustomerOpportunity;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;
use Siren\StoreRecords\Core\Interfaces\StoreIdentity;
use Siren\StoreRecords\Core\Models\StoreFact;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\StoreRecords\Service\Services\StoreIdentityService;

/**
 * Writes what a store reported about a customer into Siren's customer
 * records, through the shared identity service.
 *
 * Siren keeps a customer only for a shopper who touches its data. So a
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
        protected EngagementDatastore $engagements
    ) {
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

        $outcome = $this->identities->record($this->kind, $storeFact);
        $identity = $outcome->identity;

        if (!$identity instanceof StoreIdentity) {
            return null;
        }

        $customerId = $identity->getRecordId();
        $this->link($customerId, $opportunityId, $identity->getId());
        $this->touch($customerId);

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

    protected function storeFact(CustomerFact $fact, bool $deleted): StoreFact
    {
        return new StoreFact(
            $fact->getPropertyId() ?? $this->properties->getWritePropertyId() ?? 0,
            $fact->getIntegration(),
            $fact->getPlatformId(),
            [
                'emailHash' => $fact->getEmailHash(),
                'emailKeyId' => $fact->getEmailKeyId(),
                'name' => $fact->getName(),
                'lastSeenAt' => $this->dates->getDateStringOrNull(new DateTime()),
            ],
            $deleted,
            $fact->getChangedAt()
        );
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
    protected function link(int $customerId, int $opportunityId, int $identityId): void
    {
        $existing = Rows::of($this->customerOpportunities->andWhere([
            ['column' => 'opportunityId', 'operator' => '=', 'value' => $opportunityId],
        ], 1), CustomerOpportunity::class);

        if ($existing !== []) {
            // Linked already, to this customer or to another, which keeps it.
            return;
        }

        try {
            $this->customerOpportunities->create([
                'customerId' => $customerId,
                'opportunityId' => $opportunityId,
                'customerIdentityId' => $identityId,
            ]);
        } catch (DuplicateEntryException $e) {
            // Another request linked it first.
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function touch(int $customerId): void
    {
        $this->customers->update($customerId, ['lastSeenAt' => $this->dates->getDateStringOrNull(new DateTime())]);
    }
}
