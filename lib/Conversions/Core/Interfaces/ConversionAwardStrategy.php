<?php

namespace Siren\Conversions\Core\Interfaces;

use Siren\Conversions\Core\Events\ConversionInitialized;
use Siren\Programs\Core\Models\Program;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Strategy for awarding conversions to programs based on different business rules.
 */
interface ConversionAwardStrategy
{
    /**
     * Award conversions for the given programs and opportunity.
     *
     * @param Program[] $programs The programs eligible for conversion awards
     * @param ConversionInitialized $event The conversion initialization event
     * @param Transaction|null $transaction The transaction associated with this conversion
     * @return void
     */
    public function awardConversions(array $programs, ConversionInitialized $event, ?Transaction $transaction): void;
}
