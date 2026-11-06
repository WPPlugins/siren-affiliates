<?php

namespace Siren\Commerce\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\CustomerFact;
use Siren\Transactions\Core\Models\Transaction;

/**
 * A sale's transaction was written, before anything is scored for it.
 *
 * It fires for every sale, with or without an opportunity. Listeners that
 * keep records about the sale, such as the customer it names, run here, so
 * what they write is in place before engagements and conversions are
 * worked out.
 */
final class SaleRecorded implements Event
{
    /**
     * @param Transaction $transaction The sale's transaction.
     * @param int|null $opportunityId The shopper's opportunity, or null when the sale has none.
     * @param CustomerFact|null $customer The customer the order names, or null when it names none.
     */
    public function __construct(
        protected readonly Transaction $transaction,
        protected readonly ?int $opportunityId,
        protected readonly ?CustomerFact $customer
    ) {
    }

    public function getTransaction(): Transaction
    {
        return $this->transaction;
    }

    public function getOpportunityId(): ?int
    {
        return $this->opportunityId;
    }

    public function getCustomer(): ?CustomerFact
    {
        return $this->customer;
    }

    public static function getId(): string
    {
        return 'sale_recorded';
    }
}
