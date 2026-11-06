<?php

namespace Siren\Transactions\Database\Service;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Vendor\PHPNomad\Loader\Interfaces\HasClassDefinitions;
use Siren\Vendor\PHPNomad\Update\Interfaces\HasUpdates;
use Siren\Transactions\Core\Datastores\TransactionDetailAttribute\Interfaces\TransactionDetailAttributeDatastoreHandler as TransactionDetailAttributeDatastoreHandlerInterface;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastoreHandler;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastoreHandler;
use Siren\Transactions\Database\Service\Datastores\TransactionDetailAttribute\TransactionDetailAttributeDatabaseDatastoreHandler;
use Siren\Transactions\Database\Service\Datastores\TransactionDetail\TransactionDetailDatabaseDatastoreHandler;
use Siren\Transactions\Database\Service\Datastores\Transaction\TransactionDatabaseDatastoreHandler;
use Siren\Transactions\Database\Service\Listeners\RegisterTransactionsExpectedTables;
use Siren\Transactions\Database\Service\UpgradeRoutines\AddTransactionOpportunity;
use Siren\Transactions\Database\Service\UpgradeRoutines\AddTransactionStatusSupport;
use Siren\Transactions\Database\Service\UpgradeRoutines\AddTransactionTestFlag;
use Siren\Transactions\Database\Service\UpgradeRoutines\BackfillEarlierRefundLines;
use Siren\Transactions\Database\Service\UpgradeRoutines\CoerceTransactionDetailNullStrings;
use Siren\Transactions\Database\Service\UpgradeRoutines\InstallTransactionAttributesTable;
use Siren\Utilities\Core\Events\ExpectedTablesRequested;

/**
 * Transactions stored in its own tables: the Service half of its database
 * storage.
 */
final class Initializer implements HasClassDefinitions, HasListeners, HasUpdates
{
    public function getClassDefinitions(): array
    {
        return [
            // Transactions
            TransactionDatabaseDatastoreHandler::class => TransactionDatastoreHandler::class,
            // TransactionDetails
            TransactionDetailDatabaseDatastoreHandler::class => TransactionDetailDatastoreHandler::class,
            // TransactionDetailAttributes
            TransactionDetailAttributeDatabaseDatastoreHandler::class => TransactionDetailAttributeDatastoreHandlerInterface::class,
        ];
    }

    /**
     * @return array<class-string<\PHPNomad\Events\Interfaces\Event>, class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>|list<class-string<\PHPNomad\Events\Interfaces\CanHandle<covariant \PHPNomad\Events\Interfaces\Event>>>>
     */
    public function getListeners(): array
    {
        return [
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
            AddTransactionTestFlag::class,
            AddTransactionOpportunity::class,
            // Refund lines for refunds made before Siren wrote them.
            BackfillEarlierRefundLines::class,
        ];
    }
}
