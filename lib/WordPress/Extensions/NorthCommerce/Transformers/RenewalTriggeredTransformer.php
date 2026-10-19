<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Transformers;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Events\RenewalTriggered;
use Siren\Transactions\Core\Interfaces\OrderSaleHistory;
use Siren\Transactions\Core\Interfaces\OrderTransactionLocator;
use Siren\WordPress\Extensions\NorthCommerce\Adapters\OrderToTransactionDetailsAdapter;
use Siren\WordPress\Extensions\NorthCommerce\Services\RenewalOrderLocator;

/**
 * Raises a renewal when a North Commerce renewal order is paid.
 *
 * North Commerce charges each subscription or payment plan cycle as a new
 * order. When that order is paid it fires `nc_db_event/order.purchase`, the
 * same event a first purchase fires (see {@see RenewalOrderLocator} for how
 * the two are told apart). The renewal names the first purchase's sale as the
 * original and the renewal order as the renewal, so the renewal order's own
 * payment and refund events find its transaction like any order's.
 */
class RenewalTriggeredTransformer
{
    public const ORDER_TYPE = 'nc_order';

    public function __construct(
        protected RenewalOrderLocator $renewalOrders,
        protected OrderTransactionLocator $orderTransactions,
        protected OrderSaleHistory $sales,
        protected OrderToTransactionDetailsAdapter $detailsAdapter
    ) {
    }

    /**
     * The renewal a paid renewal order raises, or null when the order is no
     * renewal, was already raised, or renews a sale Siren never recorded.
     *
     * @param mixed $event The North Commerce event.
     * @param string $table The table the change was made to.
     * @param array<string, mixed>|null $old The order before the change.
     * @param array<string, mixed> $new The order after the change.
     * @param array<string, mixed> $processed The order as North Commerce's event expands it.
     */
    public function getRenewalTriggeredEvent($event, $table, $old, $new, $processed): ?RenewalTriggered
    {
        $orderId = Arr::get((array) $processed, 'id');

        if (!is_string($orderId) || $orderId === '') {
            return null;
        }

        $originalOrderId = $this->renewalOrders->originalOrderOf($orderId);

        if ($originalOrderId === null) {
            return null;
        }

        if ($this->sales->hasSale($orderId, self::ORDER_TYPE)) {
            return null;
        }

        $original = $this->orderTransactions->findForOrder($originalOrderId, self::ORDER_TYPE);

        if ($original === null) {
            return null;
        }

        return new RenewalTriggered(
            $original,
            $this->detailsAdapter->toArray($orderId),
            $orderId,
            self::ORDER_TYPE
        );
    }
}
