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
     * @param mixed $lines The sale's transaction details.
     */
    public static function problemWith($lines): ?string
    {
        if (!is_array($lines)) {
            return 'The sale has no readable line items.';
        }

        if (count($lines) > Limits::MAX_LINE_ITEMS) {
            return 'The sale has more than ' . Limits::MAX_LINE_ITEMS . ' line items.';
        }

        $total = 0;

        foreach ($lines as $line) {
            $value = is_array($line) ? ($line['value'] ?? null) : null;
            $quantity = is_array($line) ? ($line['quantity'] ?? 1) : null;

            // A discount line is negative, the way the WooCommerce integration
            // records it. Every other line is zero or more.
            $floor = is_array($line) && ($line['type'] ?? null) === 'discount' ? -Limits::MAX_MONEY_MINOR : 0;

            if (!is_int($value) || $value < $floor || $value > Limits::MAX_MONEY_MINOR) {
                return 'A line amount is outside the supported range of 0 to ' . Limits::MAX_MONEY_MAJOR . '.';
            }

            if (!is_int($quantity) || $quantity < 1 || $quantity > Limits::MAX_QUANTITY) {
                return 'A line quantity is outside the supported range of 1 to ' . Limits::MAX_QUANTITY . '.';
            }

            // Both factors are bounded, so the product and the running sum
            // stay far inside 64 bits.
            $total += max(0, $value) * $quantity;

            if ($total > Limits::MAX_MONEY_MINOR) {
                return 'The sale adds up to more than ' . Limits::MAX_MONEY_MAJOR . ' across its lines.';
            }
        }

        return null;
    }
}
