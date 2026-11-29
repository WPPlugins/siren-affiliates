<?php

namespace Siren\Incentives\Core\Models;

use Siren\Engagements\Core\Models\Engagement;
use Siren\Programs\Core\Interfaces\SaleRule;

/**
 * What a program's sale rules decided for the engagements on one sale.
 *
 * Each engagement is either kept, so it may earn as before, or left out by
 * the first rule that left it out. When the check could not tell who placed
 * the sale, every engagement is kept and the verdict is unchecked: the
 * program's rewards on the sale are then held for review.
 */
final class SaleRuleVerdict
{
    /**
     * @param list<Engagement> $kept
     * @param list<array{engagement: Engagement, rule: SaleRule}> $leftOut
     */
    private function __construct(
        private readonly array $kept,
        private readonly array $leftOut,
        private readonly bool $unchecked
    ) {
    }

    /**
     * Every engagement kept, as when no rule is on.
     *
     * @param list<Engagement> $engagements
     */
    public static function keepAll(array $engagements): self
    {
        return new self($engagements, [], false);
    }

    /**
     * @param list<Engagement> $kept
     * @param list<array{engagement: Engagement, rule: SaleRule}> $leftOut
     */
    public static function decided(array $kept, array $leftOut): self
    {
        return new self($kept, $leftOut, false);
    }

    /**
     * Every engagement kept, and the sale held for review, since nobody can
     * tell who placed it.
     *
     * @param list<Engagement> $engagements
     */
    public static function unchecked(array $engagements): self
    {
        return new self($engagements, [], true);
    }

    /**
     * @return list<Engagement>
     */
    public function kept(): array
    {
        return $this->kept;
    }

    /**
     * @return list<array{engagement: Engagement, rule: SaleRule}>
     */
    public function leftOut(): array
    {
        return $this->leftOut;
    }

    public function isUnchecked(): bool
    {
        return $this->unchecked;
    }

    /**
     * The ids of every engagement this verdict decided, kept or left out.
     *
     * @return list<int>
     */
    public function engagementIds(): array
    {
        return [
            ...array_map(static fn(Engagement $engagement): int => $engagement->getId(), $this->kept),
            ...array_map(static fn(array $left): int => $left['engagement']->getId(), $this->leftOut),
        ];
    }

    /**
     * The same verdict for only these engagements. Each engagement is judged
     * on its own, so a verdict on fewer is the same decision for each.
     *
     * @param list<int> $engagementIds
     */
    public function only(array $engagementIds): self
    {
        $wanted = array_fill_keys($engagementIds, true);

        return new self(
            array_values(array_filter($this->kept, static fn(Engagement $engagement): bool => isset($wanted[$engagement->getId()]))),
            array_values(array_filter($this->leftOut, static fn(array $left): bool => isset($wanted[$left['engagement']->getId()]))),
            $this->unchecked
        );
    }
}
