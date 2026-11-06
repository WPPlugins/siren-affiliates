<?php

namespace Siren\Transactions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\RefundDetails;
use Siren\Transactions\Core\Datastores\Interfaces\HasTransaction;
use Siren\Transactions\Core\Models\Transaction;

/**
 * A refund of part of an order arrived, and nothing was written for it.
 *
 * Either it was already on the transaction (a redelivery, or a back-fill wrote it), or the platform
 * did not say how much it gave back, or the order had nothing left to give
 * back. The sale's rewards stay as they are.
 *
 * @see \Siren\Transactions\Engine\Core\Listeners\RecordPartialRefundLines
 */
final class RefundNotRecorded implements Event, HasTransaction
{
    /** The refund's id is already on the transaction. */
    public const ALREADY_RECORDED = 'already_recorded';

    /**
     * The refund's id is already on the transaction, written by a back-fill.
     * That work changed no reward, on purpose, so there is nothing to retry.
     */
    public const ALREADY_BACKFILLED = 'already_backfilled';

    /** The platform said neither how much nor which lines. */
    public const AMOUNT_UNKNOWN = 'amount_unknown';

    /** The order had nothing left that this refund could give back. */
    public const NOTHING_LEFT = 'nothing_left';

    public function __construct(
        private readonly Transaction $transaction,
        private readonly RefundDetails $refund,
        private readonly string $reason
    ) {
    }

    public function getTransaction(): Transaction
    {
        return $this->transaction;
    }

    public function getRefund(): RefundDetails
    {
        return $this->refund;
    }

    /**
     * One of the class constants.
     */
    public function getReason(): string
    {
        return $this->reason;
    }

    public static function getId(): string
    {
        return 'refund_not_recorded';
    }
}
