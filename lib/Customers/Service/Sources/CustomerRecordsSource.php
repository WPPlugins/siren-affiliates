<?php

namespace Siren\Customers\Service\Sources;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Customers\Core\Datastores\Customer\Interfaces\CustomerDatastore;
use Siren\Customers\Core\Datastores\CustomerCollaborator\Interfaces\CustomerCollaboratorDatastore;
use Siren\Customers\Core\Datastores\CustomerIdentity\Interfaces\CustomerIdentityDatastore;
use Siren\Customers\Core\Datastores\CustomerMergeSuggestion\Interfaces\CustomerMergeSuggestionDatastore;
use Siren\Customers\Core\Datastores\CustomerOpportunity\Interfaces\CustomerOpportunityDatastore;
use Siren\Customers\Core\Datastores\CustomerTransaction\Interfaces\CustomerTransactionDatastore;
use Siren\Customers\Core\Interfaces\CustomerDataSource;
use Siren\Customers\Core\Models\Customer;
use Siren\Customers\Core\Models\CustomerCollaborator;
use Siren\Customers\Core\Models\CustomerDataItem;
use Siren\Customers\Core\Models\CustomerDataSubject;
use Siren\Customers\Core\Models\CustomerErasureOutcome;
use Siren\Customers\Core\Models\CustomerIdentity;
use Siren\StoreRecords\Core\Interfaces\StoreNames;

/**
 * Siren's own customer records: the customer, each store's identity of them
 * with its email hash and name, and the links from the customer to
 * opportunities, collaborators and sales, and suggestions that name them.
 *
 * Erasure removes all of it, for every customer of a merged set, dismissed
 * suggestions included. The sales themselves stay, as the sales source says.
 */
class CustomerRecordsSource implements CustomerDataSource
{
    public function __construct(
        protected CustomerDatastore $customers,
        protected CustomerIdentityDatastore $identities,
        protected CustomerOpportunityDatastore $opportunities,
        protected CustomerCollaboratorDatastore $collaborators,
        protected CustomerTransactionDatastore $transactions,
        protected CustomerMergeSuggestionDatastore $suggestions,
        protected StoreNames $storeNames
    ) {
    }

    public static function getId(): string
    {
        return 'customer-records';
    }

    /**
     * @throws DatastoreErrorException
     */
    public function export(CustomerDataSubject $subject): array
    {
        $items = [];
        $linked = false;

        foreach (array_chunk($subject->getCustomerIds(), 100) as $chunk) {
            /** @var list<Customer> $customers */
            $customers = $this->customers->andWhere([['column' => 'id', 'operator' => 'IN', 'value' => $chunk]]);

            foreach ($customers as $customer) {
                $items[] = new CustomerDataItem(
                    'siren-customer-records',
                    'Referral program: customer records',
                    'customer-' . $customer->getId(),
                    [
                        'Customer record' => (string) $customer->getId(),
                        'First seen' => $customer->getCreatedDate()->format('Y-m-d H:i:s'),
                        'Last seen' => $customer->getLastSeenAt()?->format('Y-m-d H:i:s') ?? '',
                    ]
                );
            }

            /** @var list<CustomerIdentity> $identities */
            $identities = $this->identities->andWhere([['column' => 'customerId', 'operator' => 'IN', 'value' => $chunk]]);

            foreach ($identities as $identity) {
                $items[] = new CustomerDataItem(
                    'siren-customer-identities',
                    'Referral program: how stores know you',
                    'customer-identity-' . $identity->getId(),
                    [
                        'Store' => $this->storeNames->nameOf($identity->getPropertyId()) ?? 'This store',
                        'Integration' => OpportunityIdentifiersSource::integrationName($identity->getIntegration()),
                        'Store customer ID' => $identity->getPlatformId() ?? '',
                        'Name' => $identity->getName(),
                        // The hash is not the email, and nobody can turn it back into one.
                        'Email address' => $identity->hasEmail() ? 'Kept only as a keyed hash of your email address, which Siren can\'t reverse' : '',
                        'Last seen' => $identity->getLastSeenAt()?->format('Y-m-d H:i:s') ?? '',
                    ]
                );
            }

            $linked = $linked || $this->collaborators->countAndWhere([['column' => 'customerId', 'operator' => 'IN', 'value' => $chunk]]) > 0;
        }

        if ($linked) {
            $items[] = new CustomerDataItem(
                'siren-customer-partners',
                'Referral program: partners',
                OpportunityIdentifiersSource::PARTNER_ITEM_ID,
                ['Linked to a partner of this store' => 'Yes']
            );
        }

        return $items;
    }

    public function erase(CustomerDataSubject $subject): CustomerErasureOutcome
    {
        $removed = 0;
        $collaborators = [];

        try {
            foreach (array_chunk($subject->getCustomerIds(), 100) as $chunk) {
                $byCustomer = [['column' => 'customerId', 'operator' => 'IN', 'value' => $chunk]];

                /** @var list<CustomerCollaborator> $links */
                $links = $this->collaborators->andWhere($byCustomer);

                foreach ($links as $link) {
                    $collaborators[] = $link->getCollaboratorId();
                }

                $removed += $this->identities->countAndWhere($byCustomer)
                    + $this->opportunities->countAndWhere($byCustomer)
                    + count($links)
                    + $this->transactions->countAndWhere($byCustomer);

                foreach ([$this->identities, $this->opportunities, $this->collaborators, $this->transactions] as $datastore) {
                    /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses) */
                    $datastore->deleteWhere($byCustomer);
                }

                foreach (['recordId', 'otherRecordId'] as $column) {
                    $named = [['column' => $column, 'operator' => 'IN', 'value' => $chunk]];
                    $removed += $this->suggestions->countAndWhere($named);
                    /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses) */
                    $this->suggestions->deleteWhere($named);
                }

                $byId = [['column' => 'id', 'operator' => 'IN', 'value' => $chunk]];
                $removed += $this->customers->countAndWhere($byId);
                /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses) */
                $this->customers->deleteWhere($byId);
            }
        } catch (DatastoreErrorException $e) {
            return CustomerErasureOutcome::failure('Siren could not remove this customer\'s records. Send the request again to finish it.');
        }

        return new CustomerErasureOutcome($removed, 0, [], array_values(array_unique($collaborators)));
    }
}
