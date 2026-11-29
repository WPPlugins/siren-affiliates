<?php

namespace Siren\Customers\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Commerce\Events\EarlierSaleCustomerIdentified;
use Siren\Customers\Core\Datastores\CustomerTransaction\Interfaces\CustomerTransactionDatastore;
use Siren\Customers\Core\Services\UnrecordedSaleCustomers;
use Siren\Customers\Service\Services\CustomerRecorder;
use Siren\Customers\Service\Services\SaleOpportunity;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\StoreRecords\Core\Exceptions\LiveMatchTakenException;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Links a connector-reported order customer to its copied Cloud sale.
 *
 * A sale deleted since it was copied is skipped, and so is a customer another
 * live identity already holds, since sending either again changes nothing.
 * Any other failure is thrown, so the forwarded event is undone and sent
 * again rather than losing the buyer.
 *
 * @implements CanHandle<EarlierSaleCustomerIdentified>
 */
final class RecordEarlierSaleCustomer implements CanHandle
{
    public function __construct(
        private MappingDatastore $mappings,
        private TransactionDatastore $transactions,
        private CustomerTransactionDatastore $customerTransactions,
        private SaleOpportunity $opportunities,
        private CustomerRecorder $recorder,
        private LoggerStrategy $logger,
        private ?UnrecordedSaleCustomers $unrecorded = null
    ) {
    }

    public function handle(Event $event): void
    {
        $rows = Rows::of($this->mappings->andWhere([
            ['column' => 'localType', 'operator' => '=', 'value' => 'transaction'],
            ['column' => 'externalType', 'operator' => '=', 'value' => $event->getBindingType()],
            ['column' => 'externalId', 'operator' => '=', 'value' => $event->getBindingId()],
        ], 1), Mapping::class);
        if ($rows === []) { return; }

        try {
            $transaction = $this->transactions->find($rows[0]->getLocalId());
        } catch (RecordNotFoundException $e) {
            $this->logger->info('A moved sale was deleted before its customer arrived, so it was skipped.', ['transactionId' => $rows[0]->getLocalId()]);
            return;
        }

        if (!$transaction instanceof Transaction || $transaction->isTest()) { return; }
        if ($this->customerTransactions->countAndWhere([['column' => 'transactionId', 'operator' => '=', 'value' => $transaction->getId()]]) > 0) { return; }

        try {
            $this->recorder->recordSale($event->getFact(), $transaction->getId(), $this->opportunities->of($transaction), $transaction->getCreatedDate());
            // The sale knows its customer now, so its own-purchase check may
            // read it ({@see UnrecordedSaleCustomers}).
            $this->unrecorded?->clear($transaction->getId());
        } catch (LiveMatchTakenException $e) {
            $this->logger->warning('The customer on a moved sale could not be recorded.', ['integration' => $event->getFact()->getIntegration(), 'error' => get_class($e)]);
        }
    }
}
