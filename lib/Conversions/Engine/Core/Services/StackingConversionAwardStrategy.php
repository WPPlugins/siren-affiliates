<?php

namespace Siren\Conversions\Engine\Core\Services;

use Siren\Conversions\Core\Events\ConversionInitialized;
use Siren\Conversions\Core\Interfaces\ConversionAwardStrategy;
use Siren\Programs\Core\Models\Program;
use Siren\Transactions\Core\Models\Transaction;

/**
 * A conversion award strategy that awards conversions to all eligible programs
 * without grouping or prioritization. All programs "stack" and receive conversions.
 */
class StackingConversionAwardStrategy implements ConversionAwardStrategy
{
    protected ConversionAwardService $conversionAwardService;

    public function __construct(ConversionAwardService $conversionAwardService)
    {
        $this->conversionAwardService = $conversionAwardService;
    }

    /**
     * @inheritDoc
     */
    public function awardConversions(array $programs, ConversionInitialized $event, ?Transaction $transaction): void
    {
        // Award conversions to all programs without any grouping or early termination
        foreach ($programs as $program) {
            $this->conversionAwardService->maybeAwardConversion(
                $program,
                $event->getOpportunityId(),
                $transaction,
                $event->getConversionType()
            );
        }
    }
}
