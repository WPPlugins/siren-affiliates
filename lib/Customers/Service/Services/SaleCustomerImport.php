<?php

namespace Siren\Customers\Service\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Customers\Core\Datastores\CustomerTransaction\Interfaces\CustomerTransactionDatastore;
use Siren\Customers\Core\Interfaces\SaleCustomerFacts;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\StoreRecords\Core\Exceptions\LiveMatchTakenException;
use Siren\StoreRecords\Core\Support\Rows;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Keeps the customer of every sale Siren recorded before it kept customer
 * records, as it keeps the customer of every sale since.
 *
 * A sale is Siren data, so the customer it names is kept (see
 * {@see CustomerRecorder::recordSale()}). The older import built customers
 * from the store ids on opportunities alone, and a WordPress site writes
 * those only for a signed-in visitor, so a store whose buyers came through
 * collaborators' links got almost none of its buyers. Each sale's order is
 * still in the store, kept under the sale's mapping row, so the store is
 * asked who it names ({@see SaleCustomerFacts}) and that customer is linked
 * to the sale, and to the sale's opportunity ({@see SaleOpportunity}) when no
 * other customer has it.
 *
 * A test sale is skipped, and so is a sale already linked to a customer, so
 * running it again changes nothing. Where no store can be asked, as on
 * Siren Cloud, it does nothing. A sale whose customer can't be kept is
 * logged by its integration only and skipped.
 */
class SaleCustomerImport
{
    public const PAGE_SIZE = 500;

    public function __construct(
        protected MappingDatastore $mappings,
        protected TransactionDatastore $transactions,
        protected CustomerTransactionDatastore $customerTransactions,
        protected SaleOpportunity $opportunities,
        protected SaleCustomerFacts $facts,
        protected CustomerRecorder $recorder,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @return array{sales: int, customers: int}
     * @throws DatastoreErrorException
     */
    public function run(): array
    {
        $counts = ['sales' => 0, 'customers' => 0];
        $customers = [];
        $cursor = 0;

        do {
            $rows = Rows::of($this->mappings->andWhere([
                ['column' => 'localType', 'operator' => '=', 'value' => 'transaction'],
                ['column' => 'localId', 'operator' => '>', 'value' => $cursor],
            ], self::PAGE_SIZE, null, 'localId', 'ASC'), Mapping::class);

            foreach ($rows as $row) {
                $cursor = max($cursor, $row->getLocalId());
                $customerId = $this->importSale($row);

                if ($customerId !== null) {
                    $counts['sales']++;
                    $customers[$customerId] = true;
                }
            }
        } while (count($rows) >= self::PAGE_SIZE);

        $counts['customers'] = count($customers);

        return $counts;
    }

    /**
     * @return int|null The sale's customer, when one was kept for it now.
     * @throws DatastoreErrorException
     */
    protected function importSale(Mapping $row): ?int
    {
        $transactionId = $row->getLocalId();

        if ($this->customerTransactions->countAndWhere([['column' => 'transactionId', 'operator' => '=', 'value' => $transactionId]]) > 0) {
            return null;
        }

        $fact = $this->facts->factFor($row->getExternalType(), trim((string) $row->getExternalId()));

        if ($fact === null || !$fact->namesSomeone()) {
            return null;
        }

        try {
            $transaction = $this->transactions->find($transactionId);
        } catch (RecordNotFoundException $e) {
            return null;
        }

        if (!$transaction instanceof Transaction || $transaction->isTest()) {
            return null;
        }

        try {
            return $this->recorder->recordSale($fact, $transactionId, $this->opportunities->of($transaction), $transaction->getCreatedDate());
        } catch (LiveMatchTakenException | DatastoreErrorException $e) {
            $this->logger->warning('The customer on an earlier sale could not be recorded.', [
                'integration' => $fact->getIntegration(),
                'error' => get_class($e),
            ]);

            return null;
        }
    }
}
