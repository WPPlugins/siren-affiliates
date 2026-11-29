<?php

namespace Siren\Obligations\Core\Services;

use Siren\Obligations\Core\Enums\ObligationHoldReasons;

/**
 * The holds asked for the rewards the engine is about to issue, by conversion.
 *
 * A reward is worked out in two steps that do not share a return value: the
 * program's reward pool is calculated, and then the obligation is created
 * from it. What the pool saw decides whether the reward must wait for an
 * admin, such as lines in a currency the program does not pay in. So the
 * step that sees the lines asks for a hold here, and the step that creates
 * the obligation takes it, in the same request, and creates the obligation
 * held. Nothing is stored here. The step that creates the obligation takes
 * the hold whether or not the reward comes to anything, so none is left
 * behind.
 *
 * Keyed by conversion id alone. Every org's conversions share one id
 * sequence, so a worker serving many orgs cannot mix two up.
 *
 * @see \Siren\Obligations\Engine\Service\Listeners\HoldForeignCurrencyRewards Asks for a hold.
 * @see \Siren\Incentives\Service\Services\ObligationFromTransactionService Takes it.
 */
class RewardHolds
{
    /** @var array<int, string> The reason for each conversion's hold, keyed by conversion id. */
    protected array $requested = [];

    /**
     * Asks for the reward the conversion is about to earn to be held.
     *
     * A reward holds one reason. When two are asked for, it keeps the one
     * that matters more ({@see ObligationHoldReasons::stronger()}), so a
     * foreign currency never hides that nobody could tell who bought the
     * sale.
     *
     * @param string $reason One of {@see ObligationHoldReasons}.
     */
    public function request(int $conversionId, string $reason): void
    {
        $this->requested[$conversionId] = ObligationHoldReasons::stronger($this->requested[$conversionId] ?? null, $reason) ?? $reason;
    }

    /**
     * The hold asked for the conversion's reward, or null, and forgets it, so
     * it holds one reward only.
     */
    public function take(int $conversionId): ?string
    {
        $reason = $this->requested[$conversionId] ?? null;
        unset($this->requested[$conversionId]);

        return $reason;
    }
}
