<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Transformers;

use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Events\RefundTriggered;
use Siren\Commerce\Models\RefundDetails;
use Siren\Transactions\Core\Interfaces\OrderTransactionLocator;
use Siren\Transactions\Core\Models\Transaction;

class RefundTriggeredTransformer
{
    protected OrderTransactionLocator     $orderTransactions;
    protected LoggerStrategy       $logger;

    public function __construct(
      OrderTransactionLocator $orderTransactions,
      LoggerStrategy $loggerStrategy
    ) {
        $this->logger = $loggerStrategy;
        $this->orderTransactions = $orderTransactions;
    }

    /**
     * Transforms a NorthCommerce database update event into a RefundTriggered event for order refunds.
     *
     * @param mixed $event The database event data.
     * @param string $table The name of the database table being updated.
     * @param array $old The previous record state before the update.
     * @param array $new The new record state after the update.
     * @param array $processed The processed record data containing the order ID.
     * @return RefundTriggered|null The RefundTriggered event if the order transaction is found, null otherwise.
     */
    public function getRefundTriggeredEvent($event, $table, $old, $new, $processed) : ?RefundTriggered
    {
        // North Commerce's refund events carry the order record, with no
        // refunded amount and no refund id. So a partial refund cannot say
        // how much it gave back, and is still read as a refund of the whole
        // order. TODO LIST 901104481948 tracks reading the amount.
        $orderId = Arr::get($processed, 'id');

        $transaction = $this->orderTransactions->findForOrder($orderId, 'nc_order');

        return $transaction === null ? null : new RefundTriggered($transaction, new RefundDetails(null, null, [], false, 'nc', RefundDetails::KIND_REFUND));
    }
}