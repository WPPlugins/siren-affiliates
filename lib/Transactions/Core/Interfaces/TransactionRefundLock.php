<?php

namespace Siren\Transactions\Core\Interfaces;

/**
 * Runs the work for one transaction's refund alone.
 *
 * A platform can deliver two refunds of one order at the same moment, or the
 * same refund twice. Each writes refund lines and replaces the sale's
 * rewards, and two at once would both see the same rewards and both replace
 * them. Holding the transaction while one runs keeps the second from
 * starting until the first is saved.
 *
 * @see \Siren\Transactions\Engine\Core\Listeners\RecordPartialRefundLines
 */
interface TransactionRefundLock
{
    /**
     * Runs the work while holding the transaction. A caller that already
     * holds it, as a whole refund raised from inside a partial one does, runs
     * at once.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     * @throws \Siren\Transactions\Core\Exceptions\TransactionRefundBusyException When the transaction stays held by another request, so the platform's retry can try again. It is a RuntimeException.
     */
    public function run(int $transactionId, callable $work): mixed;
}
