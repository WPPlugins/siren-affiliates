<?php

namespace Siren\Programs\Core\Earning;

/**
 * What one action earns: a percent of each sale or lead's value, or a fixed
 * amount per sale, product or lead in a currency's minor units.
 *
 * Built only through {@see self::percent()} and {@see self::amount()}, from
 * numbers and enums. It has no field that holds text.
 */
final class EarningReward
{
    private function __construct(
        public readonly EarningBasis $basis,
        public readonly ?float $percent,
        public readonly ?int $amount,
        public readonly ?Currency $currency,
    ) {
    }

    public static function percent(float $percent, EarningBasis $basis = EarningBasis::Sale): self
    {
        return new self($basis, $percent, null, null);
    }

    public static function amount(int $amount, Currency $currency, EarningBasis $basis): self
    {
        return new self($basis, null, $amount, $currency);
    }

    /**
     * `{kind: 'percent', basis, percent}` or `{kind: 'amount', basis, amount, currency}`.
     *
     * @return array{kind: string, basis: string, percent?: float, amount?: int, currency?: string}
     */
    public function toArray(): array
    {
        if ($this->percent !== null) {
            return ['kind' => 'percent', 'basis' => $this->basis->value, 'percent' => $this->percent];
        }

        return ['kind' => 'amount', 'basis' => $this->basis->value, 'amount' => (int) $this->amount, 'currency' => (string) $this->currency?->code];
    }
}
