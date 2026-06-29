<?php
namespace Siren\Commerce\Models;

class Amount
{
    protected int $value;
    protected Currency $currency;

    public function __construct(int $value, Currency $currency)
    {
        $this->value = $value;
        $this->currency = $currency;
    }

    /**
     * Returns the numeric value of this amount in the smallest currency unit (e.g., cents).
     *
     * @return int
     */
    public function getValue(): int
    {
        return $this->value;
    }

    /**
     * Returns the currency associated with this amount.
     *
     * @return Currency
     */
    public function getCurrency(): Currency
    {
        return $this->currency;
    }
}