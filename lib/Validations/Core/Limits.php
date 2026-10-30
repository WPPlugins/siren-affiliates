<?php

namespace Siren\Validations\Core;

/**
 * The numeric limits the API enforces on money, quantities and lists.
 *
 * They are documented for integrators in docs/api/validation-limits.md. Keep
 * the two in step.
 *
 * Why these numbers: every amount is stored as a whole number of minor units
 * (cents) in a signed 64-bit column, and reward maths multiplies an amount by
 * a quantity and by a percentage. Capping one amount, and one order's total,
 * at just under one billion major units keeps every product of those values
 * far inside 64 bits (99,999,999,999 cents times a 100 percent rate times one
 * hundred is still under 10^15), and it is far above any real order.
 */
class Limits
{
    /** Largest amount accepted in major units, such as dollars. */
    public const MAX_MONEY_MAJOR = 999999999.99;

    /**
     * The same limit as a stored amount, for a currency stored in hundredths.
     * A currency with another scale has another ceiling: ask
     * {@see \Siren\Commerce\Services\CurrencyAmountService::maxStored()}, or
     * validate with {@see IsStoredAmount}.
     */
    public const MAX_MONEY_MINOR = 99999999999;

    /** Largest quantity accepted on one line of an order. */
    public const MAX_QUANTITY = 1000000;

    /** Most lines accepted on one order. */
    public const MAX_LINE_ITEMS = 500;

    /** Largest id or count a JSON number carries without losing precision. */
    public const MAX_SAFE_INTEGER = 9007199254740991;

    /** Largest value accepted for a number that is not money, such as a points score. */
    public const MAX_PLAIN_NUMBER = 1000000000000;

    /**
     * Most API keys an organization may hold at once. Revoked keys do not
     * count. A key per connected site and per integration stays far below
     * this, and a list with no ceiling is one a script can grow without end.
     */
    public const MAX_API_KEYS_PER_ORG = 250;

    /**
     * Most webhook subscriptions an organization may hold. Every event is
     * delivered to each subscription that asks for it, so the count is also a
     * ceiling on the deliveries one event can cause.
     */
    public const MAX_WEBHOOKS_PER_ORG = 100;

    /** Most payouts one export request may name. */
    public const MAX_EXPORT_IDS = 10000;
}
