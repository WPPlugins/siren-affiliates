<?php

namespace Siren\Incentives\Service\Traits;

use Siren\Commerce\Models\Amount;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Incentives\Core\Exceptions\RewardNotRecalculable;
use Siren\Incentives\Core\Interfaces\CanRenew;
use Siren\Incentives\Core\Interfaces\IncentiveResolver;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Hands a recalculated pool to the program's resolver.
 *
 * @throws RewardNotRecalculable From the method below, when a resolver that
 *         reads today's engagements says the conversion no longer wins.
 *
 * A resolver that can decide between given engagements ({@see CanRenew})
 * decides between the ones the sale credited, as a renewal does, so a visit
 * after the sale cannot change who wins. Any other resolver decides as it
 * does at a sale.
 *
 * @see \Siren\Incentives\Core\Interfaces\CanRecalculateReward
 */
trait WithRewardRecalculation
{
    /**
     * @param Engagement[] $saleEngagements
     */
    protected function resolveRecalculatedReward(?Amount $pool, Conversion $conversion, ?Transaction $transaction, IncentiveResolver $resolver, array $saleEngagements): ?Amount
    {
        if ($pool === null) {
            return null;
        }

        if ($resolver instanceof CanRenew && $saleEngagements !== []) {
            return $resolver->getRenewalRewardAmount($pool, $conversion, $transaction, $saleEngagements);
        }

        $amount = $resolver->getRewardAmount($pool, $conversion, $transaction);

        // This resolver reads the engagements as they are now, so "did not
        // win" may come from a visit after the sale. Keep the reward.
        if ($amount === null) {
            throw new RewardNotRecalculable(\esc_html(sprintf('Conversion %d no longer wins under the program\'s resolver, so its reward cannot be worked out again.', $conversion->getId())));
        }

        return $amount;
    }
}
