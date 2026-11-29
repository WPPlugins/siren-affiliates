<?php

namespace Siren\Customers\Service;

use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Customers\Core\Datastores\Customer\CustomerDatastore;
use Siren\Customers\Core\Datastores\Customer\Interfaces\CustomerDatastore as CustomerDatastoreInterface;
use Siren\Customers\Core\Datastores\CustomerIdentity\CustomerIdentityDatastore;
use Siren\Customers\Core\Datastores\CustomerIdentity\Interfaces\CustomerIdentityDatastore as CustomerIdentityDatastoreInterface;
use Siren\Customers\Core\Datastores\CustomerOpportunity\CustomerOpportunityDatastore;
use Siren\Customers\Core\Datastores\CustomerOpportunity\Interfaces\CustomerOpportunityDatastore as CustomerOpportunityDatastoreInterface;
use Siren\Customers\Core\Datastores\CustomerCollaborator\CustomerCollaboratorDatastore;
use Siren\Customers\Core\Datastores\CustomerCollaborator\Interfaces\CustomerCollaboratorDatastore as CustomerCollaboratorDatastoreInterface;
use Siren\Customers\Core\Datastores\CustomerTransaction\CustomerTransactionDatastore;
use Siren\Customers\Core\Datastores\CustomerTransaction\Interfaces\CustomerTransactionDatastore as CustomerTransactionDatastoreInterface;
use Siren\Customers\Core\Datastores\CustomerMergeSuggestion\CustomerMergeSuggestionDatastore;
use Siren\Customers\Core\Datastores\CustomerMergeSuggestion\Interfaces\CustomerMergeSuggestionDatastore as CustomerMergeSuggestionDatastoreInterface;
use Siren\Customers\Core\Events\CustomerDataErased;
use Siren\Customers\Core\Events\CustomerDataSourceRegistryInitiated;
use Siren\Customers\Core\Interfaces\CustomerDataRequests;
use Siren\Customers\Core\Interfaces\CustomerEmailKeys;
use Siren\Customers\Core\Interfaces\CustomerEmailKeySecrets;
use Siren\Customers\Core\Interfaces\OwnPurchases;
use Siren\Customers\Service\Listeners\CreateNoteForErasedCustomerLinks;
use Siren\Customers\Service\Listeners\RegisterCoreCustomerDataSources;
use Siren\Customers\Service\Listeners\RegisterCustomerNoteBlueprints;
use Siren\Customers\Service\Services\ConfigCustomerEmailKeys;
use Siren\Customers\Service\Services\CustomerOwnPurchases;
use Siren\Customers\Service\Services\LocalCustomerDataRequests;
use Siren\Notes\Core\Events\NoteBlueprintRegistryInitiated;

/**
 * The Customers contracts package's Service layer: the customer datastores,
 * over whichever handlers the build's storage package binds, and export and
 * erasure of what Siren holds about a shopper.
 *
 * A site connected to Siren Cloud replaces the requests with ones that ask
 * Cloud ({@see \Siren\Customers\Remote\Service\Initializer}).
 */
final class Initializer implements HasClassDefinitions, HasListeners
{
    public function getClassDefinitions(): array
    {
        return [
            LocalCustomerDataRequests::class => CustomerDataRequests::class,
            // No store's orders here. WordPress reads them from its store plugins.
            \Siren\Customers\Service\Services\NoSaleCustomerFacts::class => \Siren\Customers\Core\Interfaces\SaleCustomerFacts::class,
            // A sale names its buyer, so the engine records them before it
            // scores the sale. The connector binds its own.
            \Siren\Customers\Service\Services\NoSaleBuyerHold::class => \Siren\Customers\Core\Interfaces\SaleBuyerHold::class,
            ConfigCustomerEmailKeys::class => [CustomerEmailKeys::class, CustomerEmailKeySecrets::class],
            // Who bought a sale themself, for the programs and distributors
            // that leave a collaborator's own purchases out.
            CustomerOwnPurchases::class => OwnPurchases::class,
            CustomerDatastore::class => CustomerDatastoreInterface::class,
            CustomerIdentityDatastore::class => CustomerIdentityDatastoreInterface::class,
            CustomerOpportunityDatastore::class => CustomerOpportunityDatastoreInterface::class,
            CustomerCollaboratorDatastore::class => CustomerCollaboratorDatastoreInterface::class,
            CustomerTransactionDatastore::class => CustomerTransactionDatastoreInterface::class,
            CustomerMergeSuggestionDatastore::class => CustomerMergeSuggestionDatastoreInterface::class,
        ];
    }

    /**
     * @return array<class-string, class-string|array<class-string>>
     */
    public function getListeners(): array
    {
        return [
            CustomerDataSourceRegistryInitiated::class => RegisterCoreCustomerDataSources::class,
            CustomerDataErased::class => CreateNoteForErasedCustomerLinks::class,
            NoteBlueprintRegistryInitiated::class => RegisterCustomerNoteBlueprints::class,
        ];
    }
}
