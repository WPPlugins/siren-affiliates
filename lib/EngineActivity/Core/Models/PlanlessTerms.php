<?php

namespace Siren\EngineActivity\Core\Models;

/**
 * What the usage summary says about an org with no plan.
 *
 * @see \Siren\EngineActivity\Core\Interfaces\PlanlessUsageTerms
 */
final class PlanlessTerms
{
    /**
     * @param string|null $kind 'no-plan', 'grace' or 'grace-ended'. Null when nothing holds the org yet, so the summary names no standing.
     * @param int|null $allowance The monthly limit, or null when no number is known.
     * @param string|null $pausesOn 'Y-m-d' a lapsed org's engine pauses, or null.
     * @param string|null $limitStartsOn 'Y-m-d' a limit starts, when it has not yet, or null.
     */
    public function __construct(
        public readonly ?string $kind,
        public readonly ?int $allowance,
        public readonly ?string $pausesOn = null,
        public readonly ?string $limitStartsOn = null
    ) {
    }
}
