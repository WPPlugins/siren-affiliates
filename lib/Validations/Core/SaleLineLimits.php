<?php

namespace Siren\Validations\Core;

/**
 * Checks the lines of a sale against the limits on money and quantities,
 * once the sale is in the shape it is recorded in: values in minor units.
 *
 * The event route checks the request before it builds the sale. A sale that
 * arrives through an inbound connection is built from another platform's
 * payload, so there is no request field to validate, and the same limits are
 * applied to the built lines here. The numbers are the ones in {@see Limits}.
 *
 * @see \Siren\Events\Core\Factories\SaleEventFactory::checkItem() The request-side check.
 */
class SaleLineLimits
{
    /**
     * Says what is wrong with the lines, or null when they are within limits.
     *
     * A line's `value` is a stored amount, and how large one may be depends
     * on the line's currency: 99,999,999,999 for a currency stored in
     * hundredths and 999,999,999 for a points currency. The caller supplies
     * that ceiling for a currency code, from
     * {@see \Siren\Commerce\Services\CurrencyAmountService::maxStored()}, the
     * same way the event route and the transaction route do. Without it every
     * line is checked as a currency stored in hundredths. The lines of each
     * currency are added up on their own.
     *
     * @param mixed $lines The sale's transaction details.
     * @param (callable(string): int)|null $maxStoredFor The largest stored amount for a currency code. '' is the default currency.
     */
    public static function problemWith($lines, ?callable $maxStoredFor = null): ?string
    {
        if (!is_array($lines)) {
            return 'The sale has no readable line items.';
        }

        if (count($lines) > Limits::MAX_LINE_ITEMS) {
            return 'The sale has more than ' . Limits::MAX_LINE_ITEMS . ' line items.';
        }

        $totals = [];

        foreach ($lines as $line) {
            $value = is_array($line) ? ($line['value'] ?? null) : null;
            $quantity = is_array($line) ? ($line['quantity'] ?? 1) : null;
            $units = is_array($line) && is_string($line['units'] ?? null) ? strtoupper(trim($line['units'])) : '';
            $max = $maxStoredFor !== null ? $maxStoredFor($units) : Limits::MAX_MONEY_MINOR;
            $in = $units !== '' ? ' in ' . $units : '';

            // A discount line is negative, the way the WooCommerce integration
            // records it. Every other line is zero or more.
            $floor = is_array($line) && ($line['type'] ?? null) === 'discount' ? -$max : 0;

            if (!is_int($value) || $value < $floor || $value > $max) {
                return $max === Limits::MAX_MONEY_MINOR
                    ? 'A line amount is outside the supported range of 0 to ' . Limits::MAX_MONEY_MAJOR . '.'
                    : 'A line amount is outside the supported range of 0 to ' . $max . $in . '.';
            }

            if (!is_int($quantity) || $quantity < 1 || $quantity > Limits::MAX_QUANTITY) {
                return 'A line quantity is outside the supported range of 1 to ' . Limits::MAX_QUANTITY . '.';
            }

            // Both factors are bounded, so the product and the running sum
            // stay far inside 64 bits.
            $totals[$units] = ($totals[$units] ?? 0) + max(0, $value) * $quantity;

            if ($totals[$units] > $max) {
                return $max === Limits::MAX_MONEY_MINOR
                    ? 'The sale adds up to more than ' . Limits::MAX_MONEY_MAJOR . ' across its lines.'
                    : 'The sale adds up to more than ' . $max . $in . ' across its lines.';
            }
        }

        return null;
    }
}
