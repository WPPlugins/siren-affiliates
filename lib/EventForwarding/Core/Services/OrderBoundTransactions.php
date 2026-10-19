<?php

namespace Siren\EventForwarding\Core\Services;

use DateTime;
use Siren\Transactions\Core\Models\Transaction;
use WeakMap;

/**
 * Transactions a connected site knows only by their order.
 *
 * A connected site forwards its sales and Cloud records the transaction, so
 * the site has no transaction of its own when the order later completes or
 * is refunded. The integrations still raise TransactionCompleted and
 * RefundTriggered with a transaction, so the site hands them one made here.
 * It has no id, and it carries the order it was made for.
 *
 * {@see TransactionReferenceWireFormat} sends such a transaction by its
 * order alone, `{"id": null, "bindingId": "1042", "bindingType": "wc_order"}`,
 * and Cloud finds its own transaction by that order, kept to the site's
 * Property (`wc_order@property:<id>`).
 *
 * Resolve this class from the container, so the code that makes these
 * transactions and the wire format share one instance.
 */
final class OrderBoundTransactions
{
    /** @var WeakMap<Transaction, array{bindingId: string, bindingType: string}> */
    private WeakMap $orders;

    public function __construct()
    {
        $this->orders = new WeakMap();
    }

    /**
     * A transaction that stands for the one Cloud recorded for the order.
     */
    public function forOrder(string $bindingId, string $bindingType): Transaction
    {
        $transaction = new Transaction(0, 'pending', new DateTime());
        $this->orders[$transaction] = ['bindingId' => $bindingId, 'bindingType' => $bindingType];

        return $transaction;
    }

    /**
     * The order a transaction made here stands for, or null for any other transaction.
     *
     * @return array{bindingId: string, bindingType: string}|null
     */
    public function orderOf(Transaction $transaction): ?array
    {
        return $this->orders[$transaction] ?? null;
    }
}
