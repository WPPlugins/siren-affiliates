<?php

namespace Siren\Commerce\Adapters;

use Siren\Commerce\Models\Currency;
use Siren\Commerce\Services\CurrencyAmountService;

/**
 * Converts the price text a form integration reports to stored amounts.
 *
 * Reading the text (symbols, thousands separators, a decimal comma) happens
 * here. The conversion to a stored integer goes through
 * {@see CurrencyAmountService}, so the currency decides the scale. Without a
 * currency the amount is read in hundredths, which is how real money is stored.
 */
class StringToIntPriceAdapter
{
    protected CurrencyAmountService $amounts;

    public function __construct(?CurrencyAmountService $amounts = null)
    {
        $this->amounts = $amounts ?? new CurrencyAmountService();
    }

    /**
     * Convert a price string to the stored integer for its currency.
     *
     * Handles various string formats, shown here for a currency stored in hundredths:
     * - "$10.00" -> 1000
     * - "10.00" -> 1000
     * - "1,234.56" -> 123456
     * - "€10,50" -> 1050 (European format)
     *
     * @param string|float|int $amount
     * @param Currency|null $currency The currency the price is in. Null reads it in hundredths.
     *
     * @return int
     */
    public function toInt($amount, ?Currency $currency = null): int
    {
        $currency = $currency ?? $this->hundredths();

        // A number needs no reading.
        if (is_int($amount) || is_float($amount)) {
            return $this->amounts->toStored($amount, $currency);
        }

        // Convert to string to handle all cases
        $amount = (string)$amount;

        // Remove currency symbols and whitespace
        $cleaned = $this->stripCurrencySymbols($amount);

        // Remove thousands separators (commas or dots depending on format)
        $cleaned = $this->normalizeDecimalSeparators($cleaned);

        return $this->amounts->toStored($cleaned, $currency);
    }

    /**
     * The definition used when the caller names no currency.
     */
    protected function hundredths(): Currency
    {
        return new Currency('', '');
    }

    /**
     * Strip common currency symbols from string.
     *
     * @param string $amount
     *
     * @return string
     */
    protected function stripCurrencySymbols(string $amount): string
    {
        // Remove all non-numeric characters except dot and comma
        $cleaned = preg_replace('/[^0-9,.]/', '', $amount);

        // Remove whitespace
        return trim($cleaned);
    }

    /**
     * Normalize decimal separators to standard dot notation.
     *
     * Handles both US format (1,234.56) and European format (1.234,56).
     *
     * @param string $amount
     *
     * @return string
     */
    protected function normalizeDecimalSeparators(string $amount): string
    {
        $commaCount = substr_count($amount, ',');
        $dotCount = substr_count($amount, '.');

        // If no separators, return as-is
        if ($commaCount === 0 && $dotCount === 0) {
            return $amount;
        }

        // Both present: the one written last marks the decimals, and the
        // other groups thousands. "1,234.56" and "1.234,56" are the same amount.
        if ($commaCount > 0 && $dotCount > 0) {
            if (strrpos($amount, ',') > strrpos($amount, '.')) {
                return str_replace(',', '.', str_replace('.', '', $amount));
            }

            return str_replace(',', '', $amount);
        }

        // One kind, written more than once, can only be grouping thousands.
        if ($commaCount > 1) {
            return str_replace(',', '', $amount);
        }

        if ($dotCount > 1) {
            return str_replace('.', '', $amount);
        }

        // Single comma, assume it's decimal separator
        if ($commaCount === 1) {
            return str_replace(',', '.', $amount);
        }

        // Single dot or already in correct format
        return $amount;
    }

    /**
     * Convert a stored amount back to the number a person reads.
     *
     * @param int $amount
     * @param Currency|null $currency The currency the amount is in. Null reads it in hundredths.
     *
     * @return float
     */
    public function toFloat(int $amount, ?Currency $currency = null): float
    {
        return $this->amounts->toFloat($amount, $currency ?? $this->hundredths());
    }

    /**
     * Convert a stored amount to a number with separators and no symbol.
     *
     * @param int $amount
     * @param string $decimalSeparator
     * @param string $thousandsSeparator
     * @param Currency|null $currency The currency the amount is in. Null reads it in hundredths.
     *
     * @return string
     */
    public function toString(int $amount, string $decimalSeparator = '.', string $thousandsSeparator = ',', ?Currency $currency = null): string
    {
        $currency = $currency ?? $this->hundredths();
        $plain = $this->amounts->toDecimalString(abs($amount), $currency);
        [$whole, $fraction] = array_pad(explode('.', $plain, 2), 2, '');
        $text = number_format((int) $whole, 0, '', $thousandsSeparator) . ($fraction !== '' ? $decimalSeparator . $fraction : '');

        return ($amount < 0 ? '-' : '') . $text;
    }
}
