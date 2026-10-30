<?php

namespace Siren\Customers\Database\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Customers\Database\Service\Datastores\Customer\CustomersTable;
use Siren\Customers\Database\Service\Datastores\CustomerIdentity\CustomerIdentitiesTable;
use Siren\Customers\Database\Service\Datastores\CustomerOpportunity\CustomerOpportunitiesTable;
use Siren\Customers\Database\Service\Datastores\CustomerCollaborator\CustomerCollaboratorsTable;
use Siren\Customers\Database\Service\Datastores\CustomerTransaction\CustomerTransactionsTable;
use Siren\Customers\Database\Service\Datastores\CustomerMergeSuggestion\CustomerMergeSuggestionsTable;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;

/**
 * Contributes the customer tables to the Utilities Status tables report.
 *
 * @implements CanHandle<ExpectedTablesRequested>
 */
class RegisterCustomersExpectedTables implements CanHandle
{
    /**
     * The status report checks tables themselves, so it takes the tables.
     */
    public function __construct(
        // @phpstan-ignore phpnomad.database.concreteTableHint
        protected CustomersTable $customers,
        // @phpstan-ignore phpnomad.database.concreteTableHint
        protected CustomerIdentitiesTable $identities,
        // @phpstan-ignore phpnomad.database.concreteTableHint
        protected CustomerOpportunitiesTable $opportunities,
        // @phpstan-ignore phpnomad.database.concreteTableHint
        protected CustomerCollaboratorsTable $collaborators,
        // @phpstan-ignore phpnomad.database.concreteTableHint
        protected CustomerTransactionsTable $transactions,
        // @phpstan-ignore phpnomad.database.concreteTableHint
        protected CustomerMergeSuggestionsTable $suggestions,
    ) {
    }

    /**
     * @param ExpectedTablesRequested $event
     */
    public function handle(Event $event): void
    {
        $event->addTable($this->customers);
        $event->addTable($this->identities);
        $event->addTable($this->opportunities);
        $event->addTable($this->collaborators);
        $event->addTable($this->transactions);
        $event->addTable($this->suggestions);
    }
}
