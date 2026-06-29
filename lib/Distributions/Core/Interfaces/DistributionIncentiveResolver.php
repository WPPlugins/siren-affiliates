<?php

namespace Siren\Distributions\Core\Interfaces;

use Siren\Commerce\Models\Amount;
use Siren\Distributions\Core\Models\Distribution;
use Siren\Metrics\Core\Models\Metric;

interface DistributionIncentiveResolver
{
    /**
     * Resolves the actual reward amount.
     *
     * @param Amount $rewardPool
     * @param Metric $currentBinding
     * @param Distribution $distribution
     * @return Amount
     */
    public function getRewardAmount(Amount $rewardPool, Metric $currentBinding, Distribution $distribution): Amount;

    /**
     * Returns the unique identifier for this resolver type used for registration and lookup.
     *
     * @return string
     */
    public static function getId(): string;

    /**
     * @return string The resolver's name.
     */
    public static function getName(): string;
}
