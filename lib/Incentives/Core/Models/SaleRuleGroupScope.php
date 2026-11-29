<?php

namespace Siren\Incentives\Core\Models;

use Siren\Programs\Core\Interfaces\SaleBuyer;
use Throwable;

/**
 * What the sale rules hold while one program group scores one sale, lead or
 * event: the verdict each program was ranked by, the failures not logged
 * yet, the programs still to mark as an own purchase, and the one buyer
 * every program of the group shares. It lives only as long as that scoring
 * ({@see \Siren\Incentives\Core\Services\SaleRuleCheck::whileScoringGroup()}).
 */
final class SaleRuleGroupScope
{
    /** @var array<int, SaleRuleVerdict> By program id. */
    public array $verdicts = [];

    /** @var array<int, Throwable> Why a program could not be judged, by program id, until it is scored and logged. */
    public array $failures = [];

    /** @var array<int, true> The programs with no rule on, which only mark an own purchase when they are scored. */
    public array $markOnly = [];

    /** @var array<int, true> The programs already scored on their verdict, or left out as losers, by program id. */
    public array $settled = [];

    /** The buyer of the sale, made once for every collaborator who clicked in the group. */
    public ?SaleBuyer $buyer = null;

    public function __construct(
        public readonly int $opportunityId,
        public readonly ?int $transactionId,
        public readonly bool $everyConversion
    ) {
    }

    /**
     * Whether this scope holds the verdicts of the conversion being judged.
     */
    public function isFor(int $opportunityId, ?int $transactionId, bool $everyConversion): bool
    {
        return $this->opportunityId === $opportunityId
            && $this->transactionId === $transactionId
            && $this->everyConversion === $everyConversion;
    }
}
