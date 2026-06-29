<?php

namespace Siren\Incentives\Core\Interfaces;

use Siren\Commerce\Models\Amount;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Transactions\Core\Models\Transaction;

interface CanRenew
{
    /**
     * Calculates the engagement amount, given a set of engagements.
     * Used when renewing a conversion, so the engagements are historical.
     *
     * @param Amount $rewardPool
     * @param Conversion $conversion
     * @param Transaction|null $transaction
     * @param Engagement[] $engagements
     * @return Amount
     */
    public function getRenewalRewardAmount(Amount $rewardPool, Conversion $conversion, ?Transaction $transaction, array $engagements): Amount;

}