<?php

namespace Siren\Transactions\Service;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore as TransactionDatastoreInterface;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore as TransactionDetailDatastoreInterface;
use Siren\Transactions\Core\Datastores\Transaction\TransactionDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetail\TransactionDetailDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastore as TransactionDetailAttributeDatastoreInterface;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\TransactionDetailAttributeDatastore;
use Siren\Transactions\Core\Events\TransactionResolverRegistryInitiated;
use Siren\Transactions\Core\Listeners\RemoveDeletedTransactionMappings;
use Siren\Transactions\Core\Events\TransactionSourceRegistryInitiated;
use Siren\Transactions\Service\Listeners\RegisterExtendedTransactionResolvers;
use Siren\Transactions\Service\Listeners\RegisterTransactionSources;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Transactions\Service\Listeners\RegisterTransactionStatusContributors;
use Siren\Transactions\Service\Listeners\RegisterTransactionsUtilitiesCounts;

final class Initializer implements HasClassDefinitions, HasListeners
{
    public function getClassDefinitions(): array
    {
        return [
            TransactionDatastore::class => TransactionDatastoreInterface::class,
            TransactionDetailDatastore::class => TransactionDetailDatastoreInterface::class,
            TransactionDetailAttributeDatastore::class => TransactionDetailAttributeDatastoreInterface::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            RecordDeleted::class => RemoveDeletedTransactionMappings::class,
            TransactionResolverRegistryInitiated::class => RegisterExtendedTransactionResolvers::class,
            TransactionSourceRegistryInitiated::class => RegisterTransactionSources::class,
            StatusReportRequested::class => [
                RegisterTransactionStatusContributors::class,
            ],
            UtilitiesInfoRequested::class => [
                RegisterTransactionsUtilitiesCounts::class,
            ],
        ];
    }
}
