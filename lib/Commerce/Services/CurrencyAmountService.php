<?php

namespace Siren\Commerce\Services;

use Siren\Commerce\Models\Currency;

/**
 * Converts between the amount a person reads and the integer Siren stores.
 *
 * This is the only place that conversion happens. The currency supplies the
 * numbers: a stored amount is the shown amount times ten to the power of the
 * currency's scale. Nothing here knows about a particular currency.
 *
 * @see Currency
 * @see docs/architecture/currency-formatting.md
 */
class CurrencyAmountService
{
    /** The largest shown amount validation accepts, in whole units. */
    public const MAX_WHOLE_UNITS = 999999999;

    /**
     * Converts a shown amount to the stored integer.
     *
     * Rounds to the nearest stored unit, with halves away from zero. A text
     * amount is read digit by digit, so "19.99" is exactly 1999 and never the
     * 1998 a float multiply and cast gives.
     *
     * @param int|float|string $amount Such as 5, 19.99 or "19.99". Anything that is not a number counts as 0.
     */
    public function toStored($amount, Currency $currency): int
    {
        $decimal = $this->toPlainDecimal($amount);

        if ($decimal === null) {
            return 0;
        }

        $negative = $decimal[0] === '-';
        $digits = ltrim($decimal, '-');
        [$whole, $fraction] = array_pad(explode('.', $digits, 2), 2, '');

        $scale = $currency->getScale();
        $kept = substr(str_pad($fraction, $scale, '0'), 0, $scale);
        $next = strlen($fraction) > $scale ? (int) $fraction[$scale] : 0;

        $text = ltrim($whole . $kept, '0');

        // Nineteen digits can pass the largest integer. Stop there.
        if (strlen($text) > 18) {
            return $negative ? PHP_INT_MIN : PHP_INT_MAX;
        }

        $stored = (int) $text;

        if ($next >= 5) {
            $stored++;
        }

        return $negative ? -$stored : $stored;
    }

    /**
     * The shown amount as a number. Use it for arithmetic, never for text.
     */
    public function toFloat(int $stored, Currency $currency): float
    {
        return $stored / (10 ** $currency->getScale());
    }

    /**
     * The shown amount as plain text: no symbol and no grouping, with the
     * currency's decimal places, such as "5.00" or "500". For CSV files and
     * payment processors.
     */
    public function toDecimalString(int $stored, Currency $currency): string
    {
        return $this->toText($stored, $currency, '.', '');
    }

    /**
     * The text a person reads: "$5.00", "¥5" or "500 FZ".
     *
     * A symbol placed before the number touches it. A symbol placed after is
     * set off by a space. A currency without a symbol shows its code after
     * the number.
     */
    public function format(int $stored, Currency $currency, string $decimalSeparator = '.', string $thousandsSeparator = ','): string
    {
        $text = $this->toText(abs($stored), $currency, $decimalSeparator, $thousandsSeparator);
        $sign = $stored < 0 ? '-' : '';
        $symbol = trim($currency->getSymbol());

        if ($symbol !== '' && $currency->getPosition() === 'before') {
            return $sign . $symbol . $text;
        }

        return $sign . $text . ' ' . ($symbol !== '' ? $symbol : $currency->getId());
    }

    /**
     * The largest stored amount validation should accept for this currency:
     * just under one billion whole units, whatever the scale.
     */
    public function maxStored(Currency $currency): int
    {
        $factor = 10 ** $currency->getScale();

        return self::MAX_WHOLE_UNITS * $factor + ($factor - 1);
    }

    /**
     * Rounds a stored amount to the currency's decimal places and writes it
     * with the given separators. Integer arithmetic throughout.
     */
    protected function toText(int $stored, Currency $currency, string $decimalSeparator, string $thousandsSeparator): string
    {
        $scale = $currency->getScale();
        $places = $currency->getDecimalPlaces();
        $negative = $stored < 0;
        $value = abs($stored);

        // Drop the digits the currency stores and does not show, rounding halves up.
        $dropped = 10 ** ($scale - $places);
        $shown = intdiv($value, $dropped) + (($value % $dropped) * 2 >= $dropped ? 1 : 0);

        $unit = 10 ** $places;
        $whole = number_format(intdiv($shown, $unit), 0, '', $thousandsSeparator);
        $text = $places > 0
            ? $whole . $decimalSeparator . str_pad((string) ($shown % $unit), $places, '0', STR_PAD_LEFT)
            : $whole;

        return ($negative && $shown !== 0 ? '-' : '') . $text;
    }

    /**
     * Reads a number as plain decimal text, such as "-12.5". Null when the
     * value is not a finite number.
     *
     * @param mixed $amount
     */
    protected function toPlainDecimal($amount): ?string
    {
        if (is_int($amount)) {
            return (string) $amount;
        }

        if (is_float($amount)) {
            if (!is_finite($amount)) {
                return null;
            }

            // Ten decimals is past any currency scale and short enough to
            // shed binary noise such as 19.989999999999998.
            return rtrim(rtrim(number_format($amount, 10, '.', ''), '0'), '.') ?: '0';
        }

        if (!is_string($amount)) {
            return null;
        }

        $text = trim($amount);

        if (preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)$/', $text) === 1) {
            $text = ltrim($text, '+');
            $negative = $text[0] === '-';
            $digits = ltrim($text, '-');

            if ($digits[0] === '.') {
                $digits = '0' . $digits;
            }

            return ($negative ? '-' : '') . $digits;
        }

        // Exponent forms such as "1e3" are numeric and rare. Let the float path read them.
        if (is_numeric($text)) {
            return $this->toPlainDecimal((float) $text);
        }

        return null;
    }
}
