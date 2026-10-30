<?php

namespace Siren\Transactions\Core\Enums;

/**
 * How a refund is written on its transaction.
 *
 * A refund is one or more transaction lines of the `refund` type, each with a
 * negative value: the money given back for one of the sale's own lines. The
 * sale's lines and its refund lines together add up to what the customer
 * kept. Each refund line names the sale line it gives back, the refund it
 * came from, how many units it returned, and when.
 *
 * A refund line's quantity is always 1 and its value is the whole amount, so
 * the usual sum of value times quantity reads it correctly. The units it
 * returned are in its `refundedQuantity` attribute.
 *
 * @see \Siren\Transactions\Engine\Core\Services\RefundLineRecorder
 */
final class RefundLines
{
    /** The line type of a refund line. */
    public const TYPE = 'refund';

    /** Attribute: the id of the sale line this refund line gives back. */
    public const REFUND_OF = 'refundOf';

    /** Attribute: the platform's id for the refund, or one Siren made up when the platform gave none. */
    public const REFUND_ID = 'refundId';

    /** Attribute: how many units of the sale line the refund returned. Absent when it returned none. */
    public const REFUNDED_QUANTITY = 'refundedQuantity';

    /** Attribute: when the refund was recorded, as an ISO 8601 date. */
    public const REFUNDED_AT = 'refundedAt';

    /** The prefix of a refund id Siren makes up for a refund the platform gave no id. */
    public const GENERATED_ID_PREFIX = 'siren-refund-';

    /** The line types that are goods the customer bought. */
    public const ITEM_TYPES = ['product', 'subscription', 'line_item'];

    public static function isRefund(string $type): bool
    {
        return $type === self::TYPE;
    }
}
