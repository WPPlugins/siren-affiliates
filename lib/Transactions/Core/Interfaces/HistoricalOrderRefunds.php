<?php

namespace Siren\Transactions\Core\Interfaces;

use Siren\Commerce\Models\OrderRefundHistory;

/**
 * Reads an order's refunds, and its lines, from the platform that keeps the
 * order: WooCommerce or Easy Digital Downloads on WordPress, Stripe on Siren
 * Cloud. Used to fill in refund lines for refunds made before Siren wrote
 * them.
 */
interface HistoricalOrderRefunds
{
    /**
     * Whether the platform can be read now. A WordPress store cannot read an
     * order early in a request, so the caller tries again later.
     */
    public function isReady(): bool;

    /**
     * The order types this reader can read now. A sale's order mapping type
     * starts with one of them, such as `wc_order` or
     * `stripe_order@property:7`. A platform whose plugin is not active is
     * left out, so its sales are not marked done unread.
     *
     * @return list<string>
     */
    public function orderTypes(): array;

    /**
     * The order's refunds, oldest first, and its lines. Null when the order
     * cannot be read, as when it is gone.
     *
     * @param string $orderType The sale's order mapping type.
     * @param string $orderId The platform's order id.
     * @throws \Siren\Transactions\Core\Exceptions\RefundHistoryUnavailableException When the connection does not let Siren read refunds now.
     * @throws \Siren\Transactions\Core\Exceptions\RefundHistoryNotAnsweredException When the platform did not answer.
     */
    public function historyFor(string $orderType, string $orderId): ?OrderRefundHistory;
}
