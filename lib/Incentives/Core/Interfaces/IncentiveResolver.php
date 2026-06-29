<?php

namespace Siren\Incentives\Core\Interfaces;

use Siren\Commerce\Models\Amount;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Transactions\Core\Models\Transaction;

interface IncentiveResolver
{

    /**
     * Resolves the actual reward amount.
     *
     * @param Amount $rewardPool
     * @param Conversion $conversion
     * @param Transaction|null $transaction
     * @return Amount
     */
    public function getRewardAmount(Amount $rewardPool, Conversion $conversion, ?Transaction $transaction): Amount;

    /**
     * Returns the unique identifier for this incentive resolver type.
     *
     * @return string
     */
    public static function getId(): string;

    /**
     * @return string The resolver's name.
     */
    public static function getName(): string;

    /**
     * @return string A brief description of what this resolver does.
     */
    public static function getDescription(): string;
}