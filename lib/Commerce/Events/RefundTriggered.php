<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\RefundDetails;
use Siren\Transactions\Core\Datastores\Interfaces\HasTransaction;
use Siren\Transactions\Core\Models\Transaction;

/**
 * A platform refunded, cancelled, or voided a whole order whose sale Siren
 * recorded.
 *
 * Every conversion on the transaction is rejected, and with it every reward
 * that has not been sent in a payout. Whatever the order had left is recorded
 * as `refund` lines on the transaction, so its lines add up to nothing.
 *
 * @see \Siren\Transactions\Engine\Core\Listeners\RecordWholeRefundLines
 * @see PartialRefundReceived For a refund of part of the order.
 */
class RefundTriggered implements Event, HasTransaction
{
    protected Transaction $transaction;
    protected readonly ?RefundDetails $refund;

    /**
     * @param Transaction $transaction The transaction to reverse.
     * @param RefundDetails|null $refund What the platform said about the refund, such as its id, when it said anything.
     */
    public function __construct(Transaction $transaction, ?RefundDetails $refund = null)
    {
        $this->transaction = $transaction;
        $this->refund = $refund;
    }

    public function getTransaction(): Transaction
    {
        return $this->transaction;
    }

    public function getRefund(): ?RefundDetails
    {
        return $this->refund;
    }

    public static function getId(): string
    {
        return 'refund_triggered';
    }
}
