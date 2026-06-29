<?php

namespace Siren\Transactions\Service;

use Siren\Vendor\PHPNomad\Datastore\Events\RecordDeleted;
use Siren\Vendor\PHPNomad\Di\Interfaces\CanSetContainer;
use Siren\Vendor\PHPNomad\Di\Traits\HasSettableContainer;
use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasControllers;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore as TransactionDatastoreInterface;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore as TransactionDetailDatastoreInterface;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastoreHandler;
use Siren\Transactions\Core\Datastores\Transaction\TransactionDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastoreHandler;
use Siren\Transactions\Core\Datastores\TransactionDetail\TransactionDetailDatastore;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastore as TransactionDetailAttributeDatastoreInterface;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\TransactionDetailAttributeDatastore;
use Siren\Transactions\Core\Events\TransactionResolverRegistryInitiated;
use Siren\Transactions\Core\Listeners\CancelRefundedTransactions;
use Siren\Transactions\Core\Listeners\RemoveDeletedTransactionMappings;
use Siren\Transactions\Service\Datastores\Transaction\TransactionDatabaseDatastoreHandler;
use Siren\Transactions\Service\Datastores\TransactionDetail\TransactionDetailDatabaseDatastoreHandler;
use Siren\Transactions\Service\Datastores\TransactionDetailAttribute\TransactionDetailAttributeDatabaseDatastoreHandler;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastoreHandler as TransactionDetailAttributeDatastoreHandlerInterface;
use Siren\Transactions\Core\Events\TransactionSourceRegistryInitiated;
use Siren\Transactions\Service\Listeners\RegisterExtendedTransactionResolvers;
use Siren\Transactions\Service\Listeners\RegisterTransactionSources;
use Siren\Transactions\Service\Rest\CreateTransaction;
use Siren\Transactions\Service\Rest\CreditCollaborator;
use Siren\Transactions\Service\Rest\GetTransactionById;
use Siren\Transactions\Service\Rest\GetTransactions;
use Siren\Transactions\Service\Rest\GetTransactionSources;
use Siren\Transactions\Service\Rest\TransactionBulkAction;
use Siren\Transactions\Service\UpgradeRoutines\AddTransactionStatusSupport;
use Siren\Transactions\Service\UpgradeRoutines\CoerceTransactionDetailNullStrings;
use Siren\Transactions\Service\UpgradeRoutines\InstallTransactionAttributesTable;
use Siren\Utilities\Core\Events\UtilitiesInfoRequested;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;
use Siren\Utilities\Core\Events\StatusReportRequested;
use Siren\Transactions\Service\Listeners\RegisterTransactionStatusContributors;
use Siren\Transactions\Service\Listeners\RegisterTransactionsExpectedTables;
use Siren\Transactions\Service\Listeners\RegisterTransactionsUtilitiesCounts;

final class Initializer implements CanSetContainer, HasClassDefinitions, HasControllers, HasListeners, HasUpdates
{
    use HasSettableContainer;

    public function getClassDefinitions(): array
    {
        return [
            // Transactions
            TransactionDatabaseDatastoreHandler::class => TransactionDatastoreHandler::class,
            TransactionDatastore::class => TransactionDatastoreInterface::class,

            // TransactionDetails
            TransactionDetailDatabaseDatastoreHandler::class => TransactionDetailDatastoreHandler::class,
            TransactionDetailDatastore::class => TransactionDetailDatastoreInterface::class,

            // TransactionDetailAttributes
            TransactionDetailAttributeDatabaseDatastoreHandler::class => TransactionDetailAttributeDatastoreHandlerInterface::class,
            TransactionDetailAttributeDatastore::class => TransactionDetailAttributeDatastoreInterface::class
        ];
    }

    /**
     * Returns REST controllers for the Transactions domain.
     *
     * @return array<class-string> Array of controller class names
     */
    public function getControllers(): array
    {
        return [
            // Static-path routes first so they take precedence over the
            // generic /{id} pattern (which matches any word-chars — "sources"
            // would otherwise be interpreted as an id and 404 on lookup).
            GetTransactions::class,
            GetTransactionSources::class,
            GetTransactionById::class,
            CreateTransaction::class,
            TransactionBulkAction::class,
            CreditCollaborator::class,
        ];
    }

    public function getListeners(): array
    {
        return [
            RecordDeleted::class => RemoveDeletedTransactionMappings::class,
            RefundTriggered::class => CancelRefundedTransactions::class,
            TransactionResolverRegistryInitiated::class => RegisterExtendedTransactionResolvers::class,
            TransactionSourceRegistryInitiated::class => RegisterTransactionSources::class,
            StatusReportRequested::class => [
                RegisterTransactionStatusContributors::class,
            ],
            UtilitiesInfoRequested::class => [
                RegisterTransactionsUtilitiesCounts::class,
            ],
            ExpectedTablesRequested::class => [
                RegisterTransactionsExpectedTables::class,
            ],
        ];
    }

    public function getRoutines(): array
    {
        return [
            InstallTransactionAttributesTable::class,
            AddTransactionStatusSupport::class,
            CoerceTransactionDetailNullStrings::class,
        ];
    }
}