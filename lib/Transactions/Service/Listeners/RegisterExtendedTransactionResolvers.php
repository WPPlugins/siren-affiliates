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
use Siren\Transactions\Core\Models\TransactionDetail;
use Siren\Transactions\Core\Enums\RefundLines;
use Siren\Transactions\Core\Services\RefundLineReader;
use Siren\EventForwarding\Core\Services\ForwardedBinding;

class RegisterExtendedTransactionResolvers implements CanHandle
{
    protected TransactionDetailDatastore $transactionDetailDatastore;
    protected TransactionDetailAdapter $transactionDetailAdapter;
    protected MappingDatastore $mappingDatastore;
    protected ?RefundLineReader $refunds;

    /**
     * @param RefundLineReader|null $refunds Reads the refund lines. The container always supplies it.
     */
    public function __construct(
        TransactionDetailDatastore $transactionDetailDatastore,
        TransactionDetailAdapter $transactionDetailAdapter,
        MappingDatastore $mappingDatastore,
        ?RefundLineReader $refunds = null
    ) {
        $this->refunds = $refunds;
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
        $event->addResolver('totalsByCurrency', function (Transaction $transaction) use ($getDetails) {
            $details = $getDetails($transaction);
            $totals = [];
            foreach ($details as $detail) {
                $currency = $detail->getValue()->getCurrency()->getId();
                $totals[$currency] = MoneyMath::add(
                    $totals[$currency] ?? 0,
                    MoneyMath::lineTotal($detail->getValue()->getValue(), $detail->getQuantity())
                );
            }
            return $totals;
        });

        $event->addResolver('totalValue', function (Transaction $transaction) use ($getDetails) {
            $totals = [];
            foreach ($getDetails($transaction) as $detail) {
                $currency = $detail->getValue()->getCurrency()->getId();
                $totals[$currency] = MoneyMath::add(
                    $totals[$currency] ?? 0,
                    MoneyMath::lineTotal($detail->getValue()->getValue(), $detail->getQuantity())
                );
            }
            return count($totals) <= 1 ? ($totals === [] ? 0 : reset($totals)) : null;
        });

        // Units sold. A refund line holds money, not units, so it is not counted.
        $event->addResolver('totalQuantity', function (Transaction $transaction) use ($getDetails) {
            $details = $getDetails($transaction);
            return array_reduce(
                $details,
                fn(int $total, TransactionDetail $detail) => RefundLines::isRefund($detail->getType())
                    ? $total
                    : MoneyMath::add($total, $detail->getQuantity()),
                0
            );
        });

        // Each refund written on the transaction, with the lines it added
        // and the sale line each gives back. See RefundLines.
        $event->addResolver('refunds', function (Transaction $transaction) use ($getDetails) {
            $refundLines = array_values(array_filter($getDetails($transaction), fn(TransactionDetail $detail) => RefundLines::isRefund($detail->getType())));

            if ($refundLines === [] || $this->refunds === null) {
                return [];
            }

            $described = $this->refunds->describe($refundLines);
            $refunds = [];

            foreach ($refundLines as $line) {
                $about = $described[$line->getId()] ?? ['refundOf' => null, 'refundId' => '', 'refundedQuantity' => 0, 'refundedAt' => null, 'kind' => null];
                $key = ($about['refundId'] !== '' ? $about['refundId'] : 'line-' . $line->getId()) . '|' . $about['kind'];
                $value = MoneyMath::lineTotal($line->getValue()->getValue(), $line->getQuantity());
                $currency = $line->getValue()->getCurrency()->getId();

                $refunds[$key] ??= [
                    'refundId' => $about['refundId'] !== '' ? $about['refundId'] : null,
                    'refundIdFromPlatform' => $about['refundId'] !== '' && !str_starts_with($about['refundId'], RefundLines::GENERATED_ID_PREFIX),
                    'refundedAt' => $about['refundedAt'],
                    'kind' => $about['kind'],
                    'amount' => 0,
                    'currency' => $currency,
                    'lines' => [],
                ];

                $refunds[$key]['amount'] = MoneyMath::add($refunds[$key]['amount'], -$value);
                $refunds[$key]['lines'][] = [
                    'id' => $line->getId(),
                    'refundOf' => $about['refundOf'],
                    'name' => $line->getName(),
                    'value' => $value,
                    'quantity' => $about['refundedQuantity'],
                    'currency' => $currency,
                ];
            }

            return array_values($refunds);
        });

        // The money refunded so far, as a positive amount, when the
        // transaction is in one currency.
        $event->addResolver('refundedValue', function (Transaction $transaction) use ($getDetails) {
            $totals = [];
            foreach ($getDetails($transaction) as $detail) {
                if (!RefundLines::isRefund($detail->getType())) {
                    continue;
                }
                $currency = $detail->getValue()->getCurrency()->getId();
                $totals[$currency] = MoneyMath::add(
                    $totals[$currency] ?? 0,
                    -MoneyMath::lineTotal($detail->getValue()->getValue(), $detail->getQuantity())
                );
            }
            return count($totals) <= 1 ? ($totals === [] ? 0 : reset($totals)) : null;
        });

        $event->addResolver('currency', function (Transaction $transaction) use ($getDetails) {
            $details = $getDetails($transaction);
            if (empty($details)) {
                return null;
            }
            $currencies = array_unique(array_map(fn(TransactionDetail $detail) => $detail->getValue()->getCurrency()->getId(), $details));
            return count($currencies) === 1 ? reset($currencies) : null;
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

        // The store whose order this is. A store moved to Cloud may hold the
        // order under its plain type from an earlier run, which names no
        // store. The qualified wc_order@property:5 the move writes for the
        // same order answers then, and failing that the migration's own
        // wpmig:property:5 row, which records the store it came from.
        $event->addResolver('sourcePropertyId', function (Transaction $transaction) use ($getMapping) {
            $mapping = $getMapping($transaction);
            if ($mapping === null) {
                return null;
            }

            $type = $mapping->getExternalType();
            $propertyId = ForwardedBinding::propertyOf($type);
            if ($propertyId !== null) {
                return $propertyId;
            }

            /** @param list<array{column: string, operator: string, value: mixed}> $conditions */
            $find = function (array $conditions) use ($transaction): ?Mapping {
                try {
                    $results = $this->mappingDatastore->andWhere(array_merge([
                        ['column' => 'localId', 'operator' => '=', 'value' => $transaction->getId()],
                        ['column' => 'localType', 'operator' => '=', 'value' => 'transaction'],
                    ], $conditions), 1);

                    return self::firstMapping($results);
                } catch (DatastoreErrorException $e) {
                    return null;
                }
            };

            $qualified = $find([
                ['column' => 'externalId', 'operator' => '=', 'value' => $mapping->getExternalId()],
                ['column' => 'externalType', 'operator' => 'LIKE', 'value' => addcslashes($type, '%_\\') . ForwardedBinding::PROPERTY_SEPARATOR . '%'],
            ]);
            if ($qualified instanceof Mapping) {
                return ForwardedBinding::propertyOf($qualified->getExternalType());
            }

            $moved = $find([['column' => 'externalType', 'operator' => 'LIKE', 'value' => 'wpmig:property:%']]);
            if (!$moved instanceof Mapping || preg_match('/^wpmig:property:(\d+)$/', $moved->getExternalType(), $matches) !== 1) {
                return null;
            }

            return (int) $matches[1];
        });
    }

    /**
     * @param array<mixed> $rows
     */
    protected static function firstMapping(array $rows): ?Mapping
    {
        foreach ($rows as $row) {
            if ($row instanceof Mapping) {
                return $row;
            }
        }

        return null;
    }
}
