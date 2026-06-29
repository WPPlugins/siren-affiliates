<?php

namespace Siren\Commerce\Adapters;

class StringToIntPriceAdapter
{
    /**
     * Convert a price string to integer (cents).
     *
     * Handles various string formats:
     * - "$10.00" -> 1000
     * - "10.00" -> 1000
     * - "1,234.56" -> 123456
     * - "€10,50" -> 1050 (European format)
     *
     * @param string|float|int $amount
     *
     * @return int
     */
    public function toInt($amount): int
    {
        // If already numeric, convert directly
        if (is_int($amount)) {
            return $amount * 100;
        }

        if (is_float($amount)) {
            return (int)($amount * 100);
        }

        // Convert to string to handle all cases
        $amount = (string)$amount;

        // Remove currency symbols and whitespace
        $cleaned = $this->stripCurrencySymbols($amount);

        // Remove thousands separators (commas or dots depending on format)
        $cleaned = $this->normalizeDecimalSeparators($cleaned);

        // Convert to float, then to cents
        $floatValue = (float)$cleaned;

        return (int)round($floatValue * 100);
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
        // Count occurrences of comma and dot
        $commaCount = substr_count($amount, ',');
        $dotCount = substr_count($amount, '.');

        // If no separators, return as-is
        if ($commaCount === 0 && $dotCount === 0) {
            return $amount;
        }

        // European format: comma is decimal separator (1.234,56)
        if ($commaCount === 1 && $dotCount > 0) {
            // Remove thousands separator (dots)
            $cleaned = str_replace('.', '', $amount);
            // Replace decimal comma with dot
            return str_replace(',', '.', $cleaned);
        }

        // US format: dot is decimal separator (1,234.56)
        if ($dotCount === 1 && $commaCount > 0) {
            // Remove thousands separator (commas)
            return str_replace(',', '', $amount);
        }

        // Single comma, assume it's decimal separator
        if ($commaCount === 1 && $dotCount === 0) {
            return str_replace(',', '.', $amount);
        }

        // Single dot or already in correct format
        return $amount;
    }

    /**
     * Convert integer cents back to float.
     *
     * @param int $amount
     *
     * @return float
     */
    public function toFloat(int $amount): float
    {
        return $amount / 100;
    }

    /**
     * Convert integer cents to formatted string.
     *
     * @param int $amount
     * @param string $decimalSeparator
     * @param string $thousandsSeparator
     *
     * @return string
     */
    public function toString(int $amount, string $decimalSeparator = '.', string $thousandsSeparator = ','): string
    {
        return number_format($this->toFloat($amount), 2, $decimalSeparator, $thousandsSeparator);
    }
}
