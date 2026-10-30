<?php

namespace Siren\Commerce\Adapters;

use Siren\Commerce\Models\Amount;
use Siren\Commerce\Models\Currency;
use Siren\Commerce\Services\CurrencyAmountService;

/**
 * Converts the float prices a store integration reports to stored amounts.
 *
 * Every conversion goes through {@see CurrencyAmountService}, so the currency
 * decides the scale. Pass the currency whenever it is known. Without one the
 * amount is read in hundredths, which is how real money is stored.
 */
class FloatToIntPriceAdapter
{
    protected CurrencyAmountService $amounts;

    public function __construct(?CurrencyAmountService $amounts = null)
    {
        $this->amounts = $amounts ?? new CurrencyAmountService();
    }

    /**
     * Converts a float price to the stored integer for its currency.
     *
     * Rounds to the nearest stored unit. 19.99 is 1999, never the 1998 a
     * float multiply and cast gives.
     *
     * @param float $amount The price amount as a float (e.g., 19.99).
     * @param Currency|null $currency The currency the price is in. Null reads it in hundredths.
     * @return int The stored amount (e.g., 1999).
     */
    public function toInt(float $amount, ?Currency $currency = null): int
    {
        return $this->amounts->toStored($amount, $currency ?? $this->hundredths());
    }

    /**
     * Converts a stored amount back to the number a person reads.
     *
     * @param int $amount The stored amount (e.g., 1999 for $19.99).
     * @param Currency|null $currency The currency the amount is in. Null reads it in hundredths.
     * @return float The shown amount (e.g., 19.99).
     */
    public function toFloat(int $amount, ?Currency $currency = null): float
    {
        return $this->amounts->toFloat($amount, $currency ?? $this->hundredths());
    }

    /**
     * Formats an Amount as text with its currency's symbol, position and decimal places.
     *
     * @param Amount $amount The amount to format.
     * @param string $decimalSeparator The decimal separator character (default: '.').
     * @param string $thousandsSeparator The thousands separator character (default: ',').
     * @return string Such as "$5.00" or "500 FZ".
     */
    public function toString(Amount $amount, $decimalSeparator = '.', $thousandsSeparator = ','): string
    {
        return $this->amounts->format($amount->getValue(), $amount->getCurrency(), $decimalSeparator, $thousandsSeparator);
    }

    /**
     * The definition used when the caller names no currency.
     */
    protected function hundredths(): Currency
    {
        return new Currency('', '');
    }
}
