<?php

namespace Siren\Incentives\Core\Services;

/**
 * The engagements a sale rule left out of each sale in this request, by
 * sale (docs/architecture/enrollers-own-purchases.md, section 2).
 *
 * A rule cancels the engagement it leaves out, so a sale that then earns
 * nothing would read as one whose engagements had ended. The step that tells
 * a manager why a sale earned nothing takes them from here and says a rule
 * left them out instead. Nothing is stored.
 *
 * @see SaleRuleCheck::leaveOut() Records them.
 * @see \Siren\Conversions\Engine\Core\Services\SaleOutcomeAnnouncer Takes them.
 */
class LeftOutEngagements
{
    /** @var array<int, array<int, true>> The engagement ids left out, by sale id. */
    protected array $leftOut = [];

    public function record(int $transactionId, int $engagementId): void
    {
        $this->leftOut[$transactionId][$engagementId] = true;
    }

    /**
     * The engagement ids left out of the sale, and forgets them.
     *
     * @return list<int>
     */
    public function take(int $transactionId): array
    {
        $ids = array_keys($this->leftOut[$transactionId] ?? []);
        unset($this->leftOut[$transactionId]);

        return $ids;
    }
}
