<?php

namespace Siren\Incentives\Core\Interfaces;

use Siren\Commerce\Models\Amount;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Transactions\Core\Models\Transaction;

/**
 * An incentive whose reward can be worked out again for a sale it already
 * rewarded, after the sale changed, such as after a refund of part of it.
 *
 * Working it out writes nothing. The caller decides what to do with the
 * amount. An incentive that does not implement this keeps its rewards as they
 * are when a sale changes.
 *
 * @see \Siren\Incentives\Engine\Core\Services\ObligationRecalculationService
 */
interface CanRecalculateReward
{
    /**
     * The reward this conversion earns from the transaction as its lines stand now.
     *
     * @param Conversion $conversion The conversion that was rewarded.
     * @param Transaction|null $transaction Its transaction.
     * @param IncentiveResolver $resolver The program's resolver.
     * @param Engagement[] $saleEngagements The engagements the sale credited in this program, so the resolver decides between them as it did at the sale, and a later visit cannot change who wins.
     * @return Amount|null The reward, or null when it comes to nothing.
     * @throws \Siren\Incentives\Core\Exceptions\RewardNotRecalculable When the reward cannot be decided the way the sale decided it. The caller keeps it as it is.
     */
    public function recalculateRewardAmount(Conversion $conversion, ?Transaction $transaction, IncentiveResolver $resolver, array $saleEngagements): ?Amount;
}
