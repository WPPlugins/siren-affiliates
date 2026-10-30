<?php

namespace Siren\Customers\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Customers\Core\Events\CustomerDataSourceRegistryInitiated;
use Siren\Customers\Service\Sources\CollaboratorRecordsSource;
use Siren\Customers\Service\Sources\CustomerRecordsSource;
use Siren\Customers\Service\Sources\OpportunityActivitySource;
use Siren\Customers\Service\Sources\OpportunityIdentifiersSource;
use Siren\Customers\Service\Sources\SalesSource;

/**
 * Registers what every build keeps about a shopper: the identifiers that lead
 * to their opportunities, the opportunities, the sales credited from them,
 * Siren's customer records, and the collaborator record of a person who
 * is also a collaborator.
 *
 * @implements CanHandle<CustomerDataSourceRegistryInitiated>
 */
class RegisterCoreCustomerDataSources implements CanHandle
{
    public function __construct(
        protected OpportunityIdentifiersSource $identifiers,
        protected SalesSource $sales,
        protected OpportunityActivitySource $opportunities,
        protected CustomerRecordsSource $customers,
        protected CollaboratorRecordsSource $collaboratorRecords
    ) {
    }

    /**
     * @param CustomerDataSourceRegistryInitiated $event
     */
    public function handle(Event $event): void
    {
        $event->addSource($this->identifiers);
        $event->addSource($this->sales);
        $event->addSource($this->opportunities);
        $event->addSource($this->customers);
        $event->addSource($this->collaboratorRecords);
    }
}
