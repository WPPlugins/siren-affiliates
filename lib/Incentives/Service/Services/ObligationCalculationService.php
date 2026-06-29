<?php

namespace Siren\Incentives\Service\Services;

use Siren\Commerce\Models\Amount;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Incentives\Core\Interfaces\CanRenew;
use Siren\Incentives\Core\Interfaces\IncentiveResolver;
use Siren\Incentives\Core\Interfaces\RewardPoolCalculationStrategy;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Service for calculating obligations from conversions.
 * Handles the flow of getting reward pool and resolving it to an obligation amount.
 */
class ObligationCalculationService
{
    protected ObligationFromTransactionService $obligationService;

    public function __construct(ObligationFromTransactionService $obligationService)
    {
        $this->obligationService = $obligationService;
    }

    /**
     * Calculate obligation amount by getting reward pool and using resolver.
     *
     * @param RewardPoolCalculationStrategy $poolStrategy
     * @param Conversion $conversion
     * @param Transaction|null $transaction
     * @param IncentiveResolver $incentiveResolver
     * @return Amount|null
     */
    public function calculateObligationAmount(
        RewardPoolCalculationStrategy $poolStrategy,
        Conversion $conversion,
        ?Transaction $transaction,
        IncentiveResolver $incentiveResolver
    ): ?Amount {
        $pool = $poolStrategy->getRewardPool($conversion, $transaction);

        if (!$pool) {
            return null;
        }

        return $incentiveResolver->getRewardAmount($pool, $conversion, $transaction);
    }

    /**
     * Calculate renewed obligation amount with historical engagements.
     *
     * @param RewardPoolCalculationStrategy $poolStrategy
     * @param Conversion $conversion
     * @param Transaction|null $transaction
     * @param IncentiveResolver $incentiveResolver
     * @param array $engagements
     * @return Amount|null
     */
    public function calculateRenewedObligationAmount(
        RewardPoolCalculationStrategy $poolStrategy,
        Conversion $conversion,
        ?Transaction $transaction,
        IncentiveResolver $incentiveResolver,
        array $engagements
    ): ?Amount {
        // If the incentive resolver type does not support renewals, bail.
        if (!$incentiveResolver instanceof CanRenew) {
            return null;
        }

        $pool = $poolStrategy->getRewardPool($conversion, $transaction);

        if (!$pool) {
            return null;
        }

        return $incentiveResolver->getRenewalRewardAmount($pool, $conversion, $transaction, $engagements);
    }

    /**
     * Create an obligation from a conversion.
     *
     * @param RewardPoolCalculationStrategy $poolStrategy
     * @param Conversion $conversion
     * @param Transaction|null $transaction
     * @param IncentiveResolver $incentiveResolver
     * @return Obligation|null
     */
    public function maybeCreateObligation(
        RewardPoolCalculationStrategy $poolStrategy,
        Conversion $conversion,
        ?Transaction $transaction,
        IncentiveResolver $incentiveResolver
    ): ?Obligation {
        $amount = $this->calculateObligationAmount($poolStrategy, $conversion, $transaction, $incentiveResolver);

        return $this->obligationService->maybeCreateObligation(
            $conversion->getId(),
            $amount,
            false
        );
    }

    /**
     * Create a renewed obligation from a conversion with historical engagements.
     *
     * @param RewardPoolCalculationStrategy $poolStrategy
     * @param Conversion $conversion
     * @param Transaction|null $transaction
     * @param IncentiveResolver $incentiveResolver
     * @param array $engagements
     * @return Obligation|null
     */
    public function maybeRenewObligation(
        RewardPoolCalculationStrategy $poolStrategy,
        Conversion $conversion,
        ?Transaction $transaction,
        IncentiveResolver $incentiveResolver,
        array $engagements
    ): ?Obligation {
        $amount = $this->calculateRenewedObligationAmount(
            $poolStrategy,
            $conversion,
            $transaction,
            $incentiveResolver,
            $engagements
        );

        return $this->obligationService->maybeCreateObligation(
            $conversion->getId(),
            $amount,
            true
        );
    }
}
