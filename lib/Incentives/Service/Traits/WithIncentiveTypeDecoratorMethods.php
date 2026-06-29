<?php

namespace Siren\Incentives\Service\Traits;

use Siren\Commerce\Models\Amount;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Incentives\Core\Interfaces\IncentiveResolver;
use Siren\Incentives\Service\Services\ConversionFromBindingsService;
use Siren\Incentives\Service\Services\ObligationFromTransactionService;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Transactions\Core\Models\Transaction;

trait WithIncentiveTypeDecoratorMethods
{
    protected ConversionFromBindingsService $conversionService;
    protected ObligationFromTransactionService $obligationService;

    /**
     * Calculates the amount using the given transaction.
     *
     * @param Conversion $conversion
     * @param Transaction $transaction
     * @param IncentiveResolver $incentiveResolver
     * @return Amount|null
     */
    abstract protected function calculateObligationAmount(Conversion $conversion, Transaction $transaction, IncentiveResolver $incentiveResolver): ?Amount;

    /**
     * Calculates the amount using the given transaction.
     *
     * @param Conversion $conversion
     * @param Transaction $transaction
     * @param IncentiveResolver $incentiveResolver
     * @param array $engagements
     * @return Amount|null
     */
    abstract protected function calculateRenewedObligationAmount(Conversion $conversion, Transaction $transaction, IncentiveResolver $incentiveResolver, array $engagements): ?Amount;

    /** @inheritDoc */
    public function maybeCreateConversions(int $opportunityId, int $programId, ?Transaction $transaction, string $conversionType): array
    {
        return $this
            ->conversionService
            ->maybeCreateConversions(
                $opportunityId,
                $programId,
                $conversionType,
                $this->getConversionTypes(),
                $transaction
            );
    }

    /** @inheritDoc */
    public function renewConversions(array $engagements, ?Transaction $transaction, string $conversionType): array
    {
        return $this
            ->conversionService
            ->renewConversions(
                $engagements,
                $conversionType,
                $this->getConversionTypes(),
                $transaction
            );
    }

    /**
     * @inheritDoc
     */
    public function maybeCreateObligation(Conversion $conversion, ?Transaction $transaction, IncentiveResolver $incentiveResolver): ?Obligation
    {
        return $this
            ->obligationService
            ->maybeCreateObligation(
                $conversion->getId(),
                $this->calculateObligationAmount($conversion, $transaction, $incentiveResolver),
                false
            );
    }

    /** @inheritDoc */
    public function maybeRenewObligation(Conversion $conversion, ?Transaction $transaction, IncentiveResolver $incentiveResolver, array $engagements): ?Obligation
    {
        return $this
            ->obligationService
            ->maybeCreateObligation(
                $conversion->getId(),
                $this->calculateRenewedObligationAmount($conversion, $transaction, $incentiveResolver, $engagements),
                true
            );
    }
}