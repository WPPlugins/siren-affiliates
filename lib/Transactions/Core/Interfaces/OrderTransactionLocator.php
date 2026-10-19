<?php

namespace Siren\Transactions\Core\Interfaces;

use Siren\Transactions\Core\Models\Transaction;

/**
 * Finds the transaction recorded for a platform order.
 *
 * Integrations ask this when an order completes or is refunded, to raise
 * TransactionCompleted or RefundTriggered for it. A site that runs its own
 * engine finds the transaction through its mappings. A site connected to
 * Siren Cloud has no transaction of its own for an order whose sale it
 * forwarded, and answers with one that stands for Cloud's, see
 * {@see \Siren\EventForwarding\Core\Services\OrderBoundTransactions}.
 */
interface OrderTransactionLocator
{
    /**
     * The transaction recorded for the order, or null when there is none.
     *
     * @param int|string $orderId The order's id on the platform.
     * @param string $orderType The mapping type of the order, such as `wc_order`.
     */
    public function findForOrder(int|string $orderId, string $orderType): ?Transaction;
}
