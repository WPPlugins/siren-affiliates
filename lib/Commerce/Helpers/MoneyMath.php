<?php

namespace Siren\Commerce\Helpers;

/**
 * Integer arithmetic for amounts held in minor units, such as cents.
 *
 * PHP turns an integer product that does not fit 64 bits into a float
 * without a word, and casting that float back to an integer yields an
 * arbitrary number. A sale of 1e18 once produced an obligation of
 * 776,627,963,145,224,192 cents that way. Every function here returns an
 * integer and stops at PHP_INT_MAX or PHP_INT_MIN instead of wrapping.
 *
 * Request validation keeps new amounts far below the point where any of this
 * matters (see Siren\Validations\Core\Limits). These functions are the second
 * line: they keep totals and rewards correct for rows written before the
 * limits existed and for values that arrive from a store integration.
 *
 * The two limits below are that second line for a single line item. They are
 * looser than the request limits on purpose, because a store integration is
 * not an API caller and its orders must not be refused for being large. The
 * largest line total they allow is 10^18, which fits a 64-bit integer.
 */
final class MoneyMath
{
    /** Largest value of one stored line, in minor units. Ten billion in a two-decimal currency. */
    public const MAX_UNIT_VALUE = 1_000_000_000_000;

    /** Largest quantity of one stored line. */
    public const MAX_QUANTITY = 1_000_000;

    /** Percentages are read to four decimal places, so 12.5 and 0.0025 are both exact. */
    private const PERCENT_SCALE = 10000;

    /**
     * Multiplies two integers and stops at the integer limits.
     *
     * The overflow test divides and never multiplies, so no float is made on
     * the way to deciding. intdiv() rounds toward zero, which is the right
     * direction for each of the four sign cases.
     */
    public static function multiply(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }

        if (($a > 0) === ($b > 0)) {
            $limit = intdiv(PHP_INT_MAX, $b);
            $overflows = $a > 0 ? $a > $limit : $a < $limit;

            return $overflows ? PHP_INT_MAX : $a * $b;
        }

        $overflows = $a > 0 ? $b < intdiv(PHP_INT_MIN, $a) : $a < intdiv(PHP_INT_MIN, $b);

        return $overflows ? PHP_INT_MIN : $a * $b;
    }

    /**
     * Adds two integers and stops at the integer limits.
     */
    public static function add(int $a, int $b): int
    {
        if ($b > 0 && $a > PHP_INT_MAX - $b) {
            return PHP_INT_MAX;
        }

        if ($b < 0 && $a < PHP_INT_MIN - $b) {
            return PHP_INT_MIN;
        }

        return $a + $b;
    }

    /**
     * Whether the product of two non-zero integers fits an integer. Checked
     * by division, before multiplying, because the overflowing product is a
     * float that has already lost the low digits.
     */
    private static function productFits(int $a, int $b): bool
    {
        // abs(PHP_INT_MIN) does not fit an int, so treat it as never fitting.
        if ($a === PHP_INT_MIN || $b === PHP_INT_MIN) {
            return false;
        }

        return abs($a) <= intdiv(PHP_INT_MAX, abs($b));
    }

    /**
     * The total of one line: its unit value times its quantity.
     */
    public static function lineTotal(int $value, int $quantity): int
    {
        return self::multiply($value, $quantity);
    }

    /**
     * A percentage of an amount, rounded to the nearest minor unit, with
     * halves rounded away from zero.
     *
     * The percentage may carry decimals, such as 12.5. It is read to four
     * decimal places and the sum is done in whole numbers, so a rate is never
     * truncated to a whole percent and no float rounding reaches the result.
     *
     * @param int|float|string $percent A number such as 10, 12.5 or "12.5". Anything else counts as 0.
     * @param bool $truncate Drop the fraction of a minor unit instead of rounding it.
     */
    public static function percentageOf(int $amount, $percent, bool $truncate = false): int
    {
        if (!is_numeric($percent) || !is_finite((float) $percent)) {
            return 0;
        }

        $scaledFloat = round(((float) $percent) * self::PERCENT_SCALE);

        if (abs($scaledFloat) > PHP_INT_MAX / 2) {
            return self::clamp($amount * (((float) $percent) / 100), $truncate);
        }

        $scaled = (int) $scaledFloat;
        $divisor = 100 * self::PERCENT_SCALE;

        if ($amount === 0 || $scaled === 0) {
            return 0;
        }

        if (!self::productFits($amount, $scaled)) {
            // Too large for exact integer maths. Fall back to a float and stop at the limits.
            return self::clamp(((float) $amount) * $scaled / $divisor, $truncate);
        }

        $product = $amount * $scaled;
        $quotient = intdiv($product, $divisor);
        $remainder = $product % $divisor;

        if (!$truncate && abs($remainder) * 2 >= $divisor) {
            $quotient += $product < 0 ? -1 : 1;
        }

        return $quotient;
    }

    /**
     * Turns a float into an integer, rounding to the nearest (or dropping the
     * fraction when asked) and stopping at the integer limits. A plain (int) cast of a float outside the integer
     * range gives an undefined result.
     */
    public static function clamp(float $value, bool $truncate = false): int
    {
        if (is_nan($value)) {
            return 0;
        }

        if ($value >= PHP_INT_MAX) {
            return PHP_INT_MAX;
        }

        if ($value <= PHP_INT_MIN) {
            return PHP_INT_MIN;
        }

        return (int) ($truncate ? ($value < 0 ? ceil($value) : floor($value)) : round($value));
    }

    /**
     * Whether a unit value may be saved. Takes the raw input, so a float or a
     * numeric string from a request is judged before anything casts it.
     *
     * @param mixed $value The value in the smallest currency unit.
     */
    public static function isUnitValueInRange($value): bool
    {
        return self::isWholeNumberWithin($value, self::MAX_UNIT_VALUE);
    }

    /**
     * @param mixed $quantity
     */
    public static function isQuantityInRange($quantity): bool
    {
        return self::isWholeNumberWithin($quantity, self::MAX_QUANTITY);
    }

    /**
     * Converts an amount in major units (9.99) to the smallest unit (999), or
     * returns null when the input is not a finite number or is out of range.
     * Rounds, never truncates: 19.99 * 100 is 1998.9999999999998 as a float.
     *
     * @param mixed $amount
     */
    public static function majorToMinorOrNull($amount, int $minorUnitsPerUnit = 100): ?int
    {
        if (!is_numeric($amount)) {
            return null;
        }

        $minor = round(((float) $amount) * $minorUnitsPerUnit);

        if (!is_finite($minor) || abs($minor) > self::MAX_UNIT_VALUE) {
            return null;
        }

        return (int) $minor;
    }

    /**
     * Whether a line's value and quantity are small enough for integer math.
     * Looser than the two checks above: it accepts a fraction, because some
     * store integrations hand over an unrounded float and the database rounds
     * it. It is the last check before a line is stored.
     *
     * @param mixed $value
     * @param mixed $quantity
     */
    public static function lineFitsIntegerMath($value, $quantity): bool
    {
        foreach ([[$value, self::MAX_UNIT_VALUE], [$quantity, self::MAX_QUANTITY]] as [$number, $limit]) {
            if (!is_numeric($number) || !is_finite((float) $number) || abs((float) $number) > $limit) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param mixed $value
     */
    private static function isWholeNumberWithin($value, int $limit): bool
    {
        if (is_int($value)) {
            return abs($value) <= $limit;
        }

        if (!is_numeric($value)) {
            return false;
        }

        $number = (float) $value;

        return is_finite($number) && floor($number) === $number && abs($number) <= $limit;
    }
}
