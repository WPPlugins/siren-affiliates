<?php

namespace Siren\Conversions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\SaleTriggered;
use Siren\Transactions\Core\Models\Transaction;

/**
 * A sale is recorded, and everything kept about it is in place, so what it
 * earns can be worked out.
 *
 * It follows {@see \Siren\Commerce\Events\SaleRecorded} for the same sale.
 * The records kept about a sale, such as its customer and the customer's
 * collaborator links, are written while SaleRecorded is handled, so they are
 * there before anything is scored here.
 *
 * @see \Siren\Conversions\Engine\Core\Listeners\RecordSale
 * @see \Siren\Conversions\Engine\Core\Listeners\InitializeSaleConversion
 */
final class SaleReadyToAward implements Event
{
    public function __construct(
        protected readonly SaleTriggered $sale,
        protected readonly Transaction $transaction
    ) {
    }

    public function getSale(): SaleTriggered
    {
        return $this->sale;
    }

    /**
     * The transaction the sale recorded.
     */
    public function getTransaction(): Transaction
    {
        return $this->transaction;
    }

    public static function getId(): string
    {
        return 'sale_ready_to_award';
    }
}
