<?php

namespace Siren\Incentives\Core\Interfaces;

use Siren\Commerce\Models\Amount;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Strategy for calculating the reward pool for an incentive.
 */
interface RewardPoolCalculationStrategy
{
    /**
     * Calculate the reward pool amount for a given conversion.
     *
     * @param Conversion $conversion
     * @param Transaction|null $transaction
     * @return Amount|null Returns null if no reward pool should be created
     */
    public function getRewardPool(Conversion $conversion, ?Transaction $transaction): ?Amount;
}
