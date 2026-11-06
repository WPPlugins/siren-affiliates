<?php

namespace Siren\Customers\Database\Service;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordCreated;
use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Vendor\PHPNomad\Tasks\Interfaces\HasTaskHandlers;
use Siren\Customers\Core\Tasks\ImportEarlierSaleCustomers;
use Siren\Customers\Service\Handlers\HandleImportEarlierSaleCustomers;
use Siren\Customers\Core\Datastores\Customer\Interfaces\CustomerDatastoreHandler;
use Siren\Customers\Core\Datastores\CustomerIdentity\Interfaces\CustomerIdentityDatastoreHandler;
use Siren\Customers\Core\Datastores\CustomerOpportunity\Interfaces\CustomerOpportunityDatastoreHandler;
use Siren\Customers\Core\Datastores\CustomerCollaborator\Interfaces\CustomerCollaboratorDatastoreHandler;
use Siren\Customers\Core\Datastores\CustomerTransaction\Interfaces\CustomerTransactionDatastoreHandler;
use Siren\Customers\Core\Datastores\CustomerMergeSuggestion\Interfaces\CustomerMergeSuggestionDatastoreHandler;
use Siren\Customers\Database\Service\Datastores\Customer\CustomerDatabaseDatastoreHandler;
use Siren\Customers\Database\Service\Datastores\CustomerIdentity\CustomerIdentityDatabaseDatastoreHandler;
use Siren\Customers\Database\Service\Datastores\CustomerOpportunity\CustomerOpportunityDatabaseDatastoreHandler;
use Siren\Customers\Database\Service\Datastores\CustomerCollaborator\CustomerCollaboratorDatabaseDatastoreHandler;
use Siren\Customers\Database\Service\Datastores\CustomerTransaction\CustomerTransactionDatabaseDatastoreHandler;
use Siren\Customers\Database\Service\Datastores\CustomerMergeSuggestion\CustomerMergeSuggestionDatabaseDatastoreHandler;
use Siren\Customers\Database\Service\Listeners\RegisterCustomersExpectedTables;
use Siren\Customers\Database\Service\Listeners\RegisterCustomerRecordsStatus;
use Siren\Customers\Database\Service\UpgradeRoutines\CreateCustomerTables;
use Siren\Customers\Database\Service\UpgradeRoutines\ImportCustomerMappings;
use Siren\Customers\Database\Service\UpgradeRoutines\RepairCustomerRecords;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Customers\Core\Events\CustomerIdentitySplit;
use Siren\Customers\Core\Events\CustomersMerged;
use Siren\Customers\Core\Events\CustomerLinkedToCollaborator;
use Siren\Customers\Core\Events\CustomerUnlinkedFromCollaborator;
use Siren\Customers\Service\Listeners\CreateNotesForCustomerChanges;
use Siren\Customers\Service\Listeners\KeepLegacyBindingsInStep;
use Siren\Customers\Service\Listeners\RegisterCustomerNoteSources;
use Siren\Customers\Service\Listeners\RegisterLinkedCustomerCountResolver;
use Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated;
use Siren\Customers\Service\Rest\GetCustomer;
use Siren\Customers\Service\Rest\ListCustomers;
use Siren\Notes\Core\Events\NoteSourceDataResolverRegistryInitiated;
use Siren\Notes\Core\Events\NoteSourceReadScopeRegistryInitiated;
use Siren\Customers\Service\Listeners\MirrorLegacyCustomerMappings;
use Siren\Customers\Service\Listeners\RecordCustomersFromStore;
use Siren\Customers\Service\Listeners\RecordSaleCustomer;
use Siren\Customers\Service\Listeners\LinkCreditedOpportunityToCustomer;
use Siren\Conversions\Core\Events\ManualAttributionRequested;
use Siren\Customers\Service\Rest\DismissCustomerSuggestion;
use Siren\Customers\Service\Rest\LinkCustomerToCollaborator;
use Siren\Customers\Service\Rest\ListCustomerSuggestions;
use Siren\Customers\Service\Rest\MergeCustomers;
use Siren\Customers\Service\Rest\SplitCustomerIdentity;
use Siren\Customers\Service\Rest\UnlinkCustomerFromCollaborator;
use Siren\Customers\Service\Listeners\RegisterCustomerRecordKind;
use Siren\Commerce\Events\CustomerCreated;
use Siren\Commerce\Events\CustomerDeleted;
use Siren\Commerce\Events\CustomerIdentified;
use Siren\Commerce\Events\CustomerUpdated;
use Siren\Commerce\Events\SaleRecorded;
use Siren\StoreRecords\Core\Events\StoreRecordKindRegistryInitiated;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;

/**
 * Customers stored in their own tables: the Service half of their database
 * storage, the customer kind of store record, the listener that records
 * customers from store events, the copy kept in step with the older mapping
 * rows, and the merchant's routes for linking, merging and splitting.
 */
final class Initializer implements HasClassDefinitions, HasListeners, HasUpdates, HasControllers, HasTaskHandlers
{
    public function getClassDefinitions(): array
    {
        return [
            CustomerDatabaseDatastoreHandler::class => CustomerDatastoreHandler::class,
            CustomerIdentityDatabaseDatastoreHandler::class => CustomerIdentityDatastoreHandler::class,
            CustomerOpportunityDatabaseDatastoreHandler::class => CustomerOpportunityDatastoreHandler::class,
            CustomerCollaboratorDatabaseDatastoreHandler::class => CustomerCollaboratorDatastoreHandler::class,
            CustomerTransactionDatabaseDatastoreHandler::class => CustomerTransactionDatastoreHandler::class,
            CustomerMergeSuggestionDatabaseDatastoreHandler::class => CustomerMergeSuggestionDatastoreHandler::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
            \Siren\Commerce\Events\EarlierSaleCustomerIdentified::class => [\Siren\Customers\Service\Listeners\RecordEarlierSaleCustomer::class],
            ExpectedTablesRequested::class => [
                RegisterCustomersExpectedTables::class,
            ],
            // Customers are a kind of store record only where their tables
            // exist. A connected site keeps none and registers no kind.
            StoreRecordKindRegistryInitiated::class => [
                RegisterCustomerRecordKind::class,
            ],
            // The one core listener for every integration's customer events.
            CustomerIdentified::class => [RecordCustomersFromStore::class],
            CustomerCreated::class => [RecordCustomersFromStore::class],
            CustomerUpdated::class => [RecordCustomersFromStore::class],
            CustomerDeleted::class => [RecordCustomersFromStore::class],
            // The customer a sale names is recorded with the sale, before
            // anything is scored.
            SaleRecorded::class => [RecordSaleCustomer::class],
            // A sale credited by hand links its new opportunity to the sale's customer.
            ManualAttributionRequested::class => [LinkCreditedOpportunityToCustomer::class],
            // While the older mapping rows are kept, every write to them is
            // copied into the customer records, and merges and splits are
            // copied back.
            RecordCreated::class => [MirrorLegacyCustomerMappings::class],
            RecordDeleted::class => [MirrorLegacyCustomerMappings::class],
            CustomersMerged::class => [KeepLegacyBindingsInStep::class, CreateNotesForCustomerChanges::class],
            CustomerIdentitySplit::class => [KeepLegacyBindingsInStep::class, CreateNotesForCustomerChanges::class],
            CustomerLinkedToCollaborator::class => [CreateNotesForCustomerChanges::class],
            CustomerUnlinkedFromCollaborator::class => [CreateNotesForCustomerChanges::class],
            // A customer has an activity feed.
            NoteSourceDataResolverRegistryInitiated::class => [RegisterCustomerNoteSources::class],
            NoteSourceReadScopeRegistryInitiated::class => [RegisterCustomerNoteSources::class],
            CollaboratorResolverRegistryInitiated::class => [RegisterLinkedCustomerCountResolver::class],
            StatusReportRequested::class => [RegisterCustomerRecordsStatus::class],
        ];
    }

    /**
     * The merchant's customer routes, only where customer tables exist.
     */
    public function getControllers(): array
    {
        return [
            ListCustomers::class,
            GetCustomer::class,
            ListCustomerSuggestions::class,
            DismissCustomerSuggestion::class,
            MergeCustomers::class,
            SplitCustomerIdentity::class,
            LinkCustomerToCollaborator::class,
            UnlinkCustomerFromCollaborator::class,
        ];
    }

    /** @return array<class-string, class-string> */
    public function getTaskHandlers(): array
    {
        return [
            // Earlier sales' customers, after the update that repairs customer records.
            ImportEarlierSaleCustomers::class => HandleImportEarlierSaleCustomers::class,
        ];
    }

    public function getRoutines(): array
    {
        return [
            CreateCustomerTables::class,
            ImportCustomerMappings::class,
            // After the import, which it puts right on a site that ran the
            // first one.
            RepairCustomerRecords::class,
        ];
    }
}
