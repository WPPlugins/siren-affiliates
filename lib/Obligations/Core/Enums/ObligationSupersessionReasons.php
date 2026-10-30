<?php

namespace Siren\Obligations\Core\Enums;

/**
 * Why an obligation was rejected and worked out again.
 *
 * @see \Siren\Obligations\Core\Models\ObligationSupersession
 */
final class ObligationSupersessionReasons
{
    /** Part of the sale was refunded. */
    public const Refund = 'refund';

    /** The sale's lines changed some other way. */
    public const TransactionChanged = 'transaction_changed';

    /** The longest reason the table stores. */
    public const MAX_LENGTH = 64;
}
