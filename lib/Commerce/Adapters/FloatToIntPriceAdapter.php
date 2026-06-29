<?php

namespace Siren\Commerce\Adapters;

use Siren\Vendor\PHPNomad\Utils\Helpers\Str;
use Siren\Commerce\Models\Amount;

class FloatToIntPriceAdapter
{
    /**
     * Converts a float price value to integer representation in smallest currency units.
     *
     * @param float $amount The price amount as a float (e.g., 19.99).
     * @return int The amount converted to smallest currency units by multiplying by 100 (e.g., 1999).
     */
    public function toInt(float $amount): int
    {
        return (int) ($amount * 100);
    }

    /**
     * Converts an integer price value from smallest currency units back to a float.
     *
     * @param int $amount The price amount in smallest currency units (e.g., 1999 for $19.99).
     * @return float The amount converted to standard float representation by dividing by 100 (e.g., 19.99).
     */
    public function toFloat(int $amount): float
    {
        return $amount / 100;
    }

    /**
     * Formats an Amount as a localized currency string with symbol.
     *
     * @param Amount $amount The amount to format.
     * @param string $decimalSeparator The decimal separator character (default: '.').
     * @param string $thousandsSeparator The thousands separator character (default: ',').
     * @return string The formatted currency string with symbol positioned according to currency settings.
     */
    public function toString(Amount $amount, $decimalSeparator = '.', $thousandsSeparator = ','): string
    {
        $result = number_format($this->toFloat($amount->getValue()), 2, $decimalSeparator, $thousandsSeparator);

        if($amount->getCurrency()->getPosition() === 'after'){
            return Str::append($result, $amount->getCurrency()->getSymbol());
        } else{
            return Str::prepend($result, $amount->getCurrency()->getSymbol());
        }
    }
}