<?php

namespace Siren\Transactions\Core\Interfaces;

use Siren\Commerce\Models\OrderRefundHistory;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Fills in the refund lines of a sale whose refunds came before Siren wrote
 * refunds on transactions, and gives its older lines the platform's line ids.
 *
 * It writes lines and line attributes only. It raises no event and changes
 * no reward, conversion or balance, since those refunds were handled, or
 * not, by the rules of their day. Running it again adds nothing.
 */
interface HistoricalRefundRepair
{
    /**
     * @return array{refunds: int, lineIds: int} How many refunds it wrote, and how many sale lines it gave a line id.
     */
    public function repair(Transaction $transaction, OrderRefundHistory $history): array;
}
