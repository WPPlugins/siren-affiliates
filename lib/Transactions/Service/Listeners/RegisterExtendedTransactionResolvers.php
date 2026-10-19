<?php

namespace Siren\Transactions\Service\Listeners;

use Siren\Commerce\Helpers\MoneyMath;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Transactions\Core\Datastores\TransactionDetail\Interfaces\TransactionDetailDatastore;
use Siren\Transactions\Core\Events\TransactionResolverRegistryInitiated;
use Siren\Transactions\Core\Models\Adapters\TransactionDetailAdapter;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Core\Models\TransactionDetail;use Siren\EventForwarding\Core\Services\ForwardedBinding;

class RegisterExtendedTransactionResolvers implements CanHandle
{
    protected TransactionDetailDatastore $transactionDetailDatastore;
    protected TransactionDetailAdapter $transactionDetailAdapter;
    protected MappingDatastore $mappingDatastore;

    public function __construct(
        TransactionDetailDatastore $transactionDetailDatastore,
        TransactionDetailAdapter $transactionDetailAdapter,
        MappingDatastore $mappingDatastore
    ) {
        $this->transactionDetailDatastore = $transactionDetailDatastore;
        $this->transactionDetailAdapter = $transactionDetailAdapter;
        $this->mappingDatastore = $mappingDatastore;
    }

    /**
     * Registers extended transaction field resolvers for transaction details and computed totals.
     *
     * @param TransactionResolverRegistryInitiated $event The registry event to add resolvers to
     * @return void
     */
    public function handle(Event $event): void
    {
        // Cache details per transaction to avoid multiple queries for related fields
        $detailsCache = [];

        $getDetails = function (Transaction $transaction) use (&$detailsCache): array {
            $id = $transaction->getId();
            if (!isset($detailsCache[$id])) {
                try {
                    $detailsCache[$id] = $this->transactionDetailDatastore->getDetailsForTransactionId($id);
                } catch (RecordNotFoundException|DatastoreErrorException $e) {
                    $detailsCache[$id] = [];
                }
            }
            return $detailsCache[$id];
        };

        $event->addResolver('details', function (Transaction $transaction) use ($getDetails) {
            $details = $getDetails($transaction);
            return array_map(
                fn(TransactionDetail $detail) => $this->transactionDetailAdapter->toArray($detail),
                $details
            );
        });

        $event->addResolver('detailCount', function (Transaction $transaction) use ($getDetails) {
            return count($getDetails($transaction));
        });

        // A detail's value is its unit price, so a line is worth value x quantity.
        // Commission math uses the same product, see
        // SaleTransactionPercentageRewardPoolCalculation and TransactionTotalService.
        $event->addResolver('totalValue', function (Transaction $transaction) use ($getDetails) {
            $details = $getDetails($transaction);
            return array_reduce(
                $details,
                fn(int $total, TransactionDetail $detail) => MoneyMath::add($total, MoneyMath::lineTotal($detail->getValue()->getValue(), $detail->getQuantity())),
                0
            );
        });

        $event->addResolver('totalQuantity', function (Transaction $transaction) use ($getDetails) {
            $details = $getDetails($transaction);
            return array_reduce(
                $details,
                fn(int $total, TransactionDetail $detail) => MoneyMath::add($total, $detail->getQuantity()),
                0
            );
        });

        $event->addResolver('currency', function (Transaction $transaction) use ($getDetails) {
            $details = $getDetails($transaction);
            if (empty($details)) {
                return null;
            }
            return $details[0]->getValue()->getCurrency()->getId();
        });

        // Cache mappings per transaction to avoid N+1 queries
        $mappingCache = [];

        /**
         * Looks up the external mapping for a transaction to determine its source integration.
         *
         * @param Transaction $transaction The transaction to look up the mapping for.
         * @return Mapping|null The mapping record, or null if no mapping exists.
         */
        $getMapping = function (Transaction $transaction) use (&$mappingCache): ?Mapping {
            $id = $transaction->getId();
            if (!array_key_exists($id, $mappingCache)) {
                try {
                    $results = $this->mappingDatastore->andWhere([
                        ['column' => 'localId', 'operator' => '=', 'value' => $id],
                        ['column' => 'localType', 'operator' => '=', 'value' => 'transaction'],
                        // A migrated transaction also has the migration's own
                        // mapping (externalType "wpmig:property:{id}"). That row
                        // records where it came from, not the order it is for.
                        ['column' => 'externalType', 'operator' => 'NOT LIKE', 'value' => 'wpmig:%'],
                    ], 1);
                    $mappingCache[$id] = Arr::get($results, 0);
                } catch (DatastoreErrorException $e) {
                    $mappingCache[$id] = null;
                }
            }
            return $mappingCache[$id];
        };

        $event->addResolver('source', function (Transaction $transaction) use ($getMapping) {
            $type = $getMapping($transaction)?->getExternalType();

            // A connected site's order is recorded as wc_order@property:5. Show wc_order.
            return $type === null ? null : ForwardedBinding::unqualify($type);
        });

        $event->addResolver('sourceId', function (Transaction $transaction) use ($getMapping) {
            return $getMapping($transaction)?->getExternalId();
        });
    }
}
