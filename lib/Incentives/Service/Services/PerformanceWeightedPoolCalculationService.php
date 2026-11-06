<?php

namespace Siren\Incentives\Service\Services;

use Siren\Vendor\PHPNomad\Utils\Helpers\Num;
use Siren\Commerce\Models\Amount;

class PerformanceWeightedPoolCalculationService
{
  /**
   * Calculate a reward amount for a performance-weighted pool.
   *
   * @param Amount $rewardPool     The total reward amount that can be earned.
   * @param int    $totalBindings  The total value of all points eligible to receive this reward.
   * @param int    $currentBinding The current binding that's eligible.
   *
   * @return Amount
   */
  public function calculateAmount(Amount $rewardPool, int $totalBindings, int $currentBinding): Amount
  {
    if ($totalBindings === 0) {
      return new Amount(0, $rewardPool->getCurrency());
    }

    $percentOfTriggers = $currentBinding / $totalBindings;
    $share = Num::floatToInt($percentOfTriggers * $rewardPool->getValue());

    return new Amount($share, $rewardPool->getCurrency());
  }
}
