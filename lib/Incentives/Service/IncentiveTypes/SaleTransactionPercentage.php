<?php

namespace Siren\Incentives\Service\IncentiveTypes;

use Siren\Programs\Core\Models\Program;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Incentives\Core\Interfaces\Incentive as IncentiveInterface;
use Siren\Incentives\Core\Interfaces\IncentiveResolver;
use Siren\Incentives\Core\Interfaces\CanRecalculateReward;
use Siren\Incentives\Service\Traits\WithRewardRecalculation;
use Siren\Commerce\Models\Amount;
use Siren\Incentives\Service\Services\ConversionFromBindingsService;
use Siren\Incentives\Service\Services\ObligationFromTransactionService;
use Siren\Incentives\Service\Services\StandardConversionEligibilityService;
use Siren\Incentives\Service\Strategies\SaleTransactionPercentageRewardPoolCalculation;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Transactions\Core\Models\Transaction;

class SaleTransactionPercentage implements IncentiveInterface, CanRecalculateReward
{
    use WithRewardRecalculation;

    protected SaleTransactionPercentageRewardPoolCalculation $poolStrategy;
    protected StandardConversionEligibilityService $eligibilityService;
    protected ConversionFromBindingsService $conversionService;
    protected ObligationFromTransactionService $obligationService;

    public function __construct(
        SaleTransactionPercentageRewardPoolCalculation $poolStrategy,
        StandardConversionEligibilityService           $eligibilityService,
        ConversionFromBindingsService                  $conversionService,
        ObligationFromTransactionService               $obligationService
    ) {
        $this->poolStrategy = $poolStrategy;
        $this->eligibilityService = $eligibilityService;
        $this->conversionService = $conversionService;
        $this->obligationService = $obligationService;
    }

    public function shouldRun(Program $program): bool
    {
        return $this->eligibilityService->shouldRun($program, $this->getConversionTypes());
    }

    public function getConversionTypes(): array
    {
        //TODO: MOVE THIS MAGIC STRING TO AN ENUM.
        return ['sale', 'renewal'];
    }

    public function maybeCreateConversions(int $opportunityId, int $programId, ?Transaction $transaction, string $conversionType): array
    {
        return $this->conversionService->maybeCreateConversions(
            $opportunityId,
            $programId,
            $conversionType,
            $this->getConversionTypes(),
            $transaction
        );
    }

    public function renewConversions(array $engagements, ?Transaction $transaction, string $conversionType): array
    {
        return $this->conversionService->renewConversions(
            $engagements,
            $conversionType,
            $this->getConversionTypes(),
            $transaction
        );
    }

    /** @inheritDoc */
    public function maybeCreateObligation(Conversion $conversion, ?Transaction $transaction, IncentiveResolver $incentiveResolver): ?Obligation
    {
        $pool = $this->poolStrategy->getRewardPool($conversion, $transaction);

        if (!$pool) {
            return null;
        }

        $amount = $incentiveResolver->getRewardAmount($pool, $conversion, $transaction);

        return $this->obligationService->maybeCreateObligation($conversion->getId(), $amount, false);
    }

    /** @inheritDoc */
    public function recalculateRewardAmount(Conversion $conversion, ?Transaction $transaction, IncentiveResolver $resolver, array $saleEngagements): ?Amount
    {
        return $this->resolveRecalculatedReward($this->poolStrategy->getRewardPool($conversion, $transaction), $conversion, $transaction, $resolver, $saleEngagements);
    }

    public function maybeRenewObligation(Conversion $conversion, ?Transaction $transaction, IncentiveResolver $incentiveResolver, array $engagements): ?Obligation
    {
        $pool = $this->poolStrategy->getRewardPool($conversion, $transaction);

        if (!$pool) {
            return null;
        }

        $amount = $incentiveResolver->getRenewalRewardAmount($pool, $conversion, $transaction, $engagements);

        return $this->obligationService->maybeCreateObligation($conversion->getId(), $amount, true);
    }

    /**
     * Returns the unique identifier for this incentive type.
     *
     * @return string The incentive type identifier 'saleTransactionPercentage'.
     */
    public static function getId(): string
    {
        return 'saleTransactionPercentage';
    }

    public static function getName(): string
    {
        return 'Percentage of Transaction';
    }

    public static function getDescription(): string
    {
        return 'Rewards a percentage of the transaction total';
    }
}
