<?php

namespace Siren\Conversions\Core\Interfaces;

use Siren\Conversions\Core\Models\Conversion;
use Siren\Programs\Core\Models\Program;
use Siren\Transactions\Core\Models\Transaction;

/**
 * Awards a conversion to one program, for an award strategy to call once it
 * has chosen the programs that earn.
 *
 * The Conversions engine meets it. A strategy in another domain, such as the
 * program groups one, depends on this contract, never on the engine's classes.
 */
interface ConversionAwarder
{
    /**
     * Attempts to award a conversion for a specific program.
     *
     * @param Program $program The program to award the conversion to
     * @param int $opportunityId The opportunity ID
     * @param Transaction|null $transaction The transaction associated with the conversion
     * @param string $conversionType The type of conversion
     * @return Conversion[] The conversions that were awarded
     */
    public function maybeAwardConversion(Program $program, int $opportunityId, ?Transaction $transaction, string $conversionType): array;
}
