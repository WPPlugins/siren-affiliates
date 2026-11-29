<?php

namespace Siren\Conversions\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Transactions\Core\Models\Transaction;

/**
 * A sale was recorded for a visitor a collaborator had engaged, and no
 * program awarded a conversion for it.
 *
 * The visitor matched at least one engagement, so the sale is a near miss. A
 * sale nothing matched never raises this. The reason is one of the codes of
 * {@see \Siren\Conversions\Core\Interfaces\SaleIngestion}: `engagement_used`,
 * `engagement_ended` or `not_awarded`. An `engagement_ended` sale whose
 * engagements a sale rule left out of it says so, since it was the rule that
 * cancelled them.
 *
 * @see \Siren\Conversions\Engine\Core\Services\SaleOutcomeAnnouncer
 */
final class SaleEarnedNothing implements Event
{
    /**
     * @param list<Engagement> $engagements The engagements the reason rests on.
     * @param bool $leftOutBySaleRule A sale rule left every one of them out of this sale.
     */
    public function __construct(
        protected readonly Transaction $transaction,
        protected readonly int $opportunityId,
        protected readonly string $reason,
        protected readonly array $engagements,
        protected readonly bool $leftOutBySaleRule = false
    ) {
    }

    /**
     * Whether a sale rule left out of this sale every engagement the reason
     * rests on.
     */
    public function wasLeftOutBySaleRule(): bool
    {
        return $this->leftOutBySaleRule;
    }

    public function getTransaction(): Transaction
    {
        return $this->transaction;
    }

    public function getOpportunityId(): int
    {
        return $this->opportunityId;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    /**
     * @return list<Engagement>
     */
    public function getEngagements(): array
    {
        return $this->engagements;
    }

    public static function getId(): string
    {
        return 'sale_earned_nothing';
    }
}
