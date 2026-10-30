<?php

namespace Siren\Obligations\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Obligations\Core\Models\ObligationSupersession;
use Siren\Transactions\Core\Datastores\Interfaces\HasTransaction;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Obligations\Core\Models\TransactionChange;

/**
 * A sale's rewards were worked out again after the sale changed.
 *
 * Raised once per change, after every reward on the transaction was looked
 * at. Each reward that was not yet paid and came to a different amount was
 * rejected and, unless the new amount was nothing, replaced by a new
 * obligation. Rewards already in a payout that was sent were left as they
 * are, because money that has gone out is committed.
 *
 * @see \Siren\Incentives\Engine\Core\Services\ObligationRecalculationService
 * @see \Siren\Notes\Engine\Service\Listeners\CreateNotesForObligationsRecalculated
 */
final class ObligationsRecalculated implements Event, HasTransaction
{
    /**
     * @param Transaction $transaction The transaction that changed.
     * @param TransactionChange $change What changed it.
     * @param ObligationSupersession[] $supersessions Each rejected obligation and the one that replaced it, if any.
     * @param array<int, int> $paid Obligation id to payout id, for each reward left alone because its payout was sent.
     * @param int[] $unchanged Obligations whose reward came to the same amount, left as they are.
     * @param array<int, int> $conversionIds Obligation id to conversion id, for every obligation named here.
     */
    public function __construct(
        private readonly Transaction $transaction,
        private readonly TransactionChange $change,
        private readonly array $supersessions,
        private readonly array $paid = [],
        private readonly array $unchanged = [],
        private readonly array $conversionIds = []
    ) {
    }

    public function getTransaction(): Transaction
    {
        return $this->transaction;
    }

    public function getChange(): TransactionChange
    {
        return $this->change;
    }

    /**
     * @return ObligationSupersession[]
     */
    public function getSupersessions(): array
    {
        return $this->supersessions;
    }

    /**
     * @return array<int, int>
     */
    public function getPaid(): array
    {
        return $this->paid;
    }

    /**
     * @return int[]
     */
    public function getUnchanged(): array
    {
        return $this->unchanged;
    }

    public function getConversionId(int $obligationId): ?int
    {
        return $this->conversionIds[$obligationId] ?? null;
    }

    /**
     * Whether anything was rejected or replaced.
     */
    public function changedAnything(): bool
    {
        return $this->supersessions !== [];
    }

    public static function getId(): string
    {
        return 'obligations_recalculated';
    }
}
