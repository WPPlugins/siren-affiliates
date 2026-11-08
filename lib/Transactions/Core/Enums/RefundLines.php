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

    /** Attribute: how the platform ended the order, one of {@see \Siren\Commerce\Models\RefundDetails::KINDS}. Absent when it did not say. */
    public const KIND = 'refundKind';

    /**
     * Attribute: the refund was written from the store's record of it, by a
     * back-fill, and not by its own live delivery. The back-fill works no
     * rewards out, and no later delivery of the refund may do so either.
     */
    public const BACKFILLED = 'backfilled';

    /** The prefix of a refund id Siren makes up for a refund the platform gave no id. */
    public const GENERATED_ID_PREFIX = 'siren-refund-';

    /** The line types that are goods the customer bought. */
    public const ITEM_TYPES = ['product', 'subscription', 'line_item'];

    /**
     * When Siren began writing refunds as lines as they happened. A refund
     * from then on is written by its own live delivery, which also works the
     * sale's rewards out again and leaves notes, so a back-fill writes only
     * refunds made before it and leaves later ones to that delivery, however
     * late it arrives.
     *
     * The refund-lines code (PR #650, merge f25bf3a93) first ran on Siren
     * Cloud in the Railway deployment created 2026-10-28T01:11:15Z, at sha
     * 3ef6bee40. The two deployments before it failed. A refund made before
     * that got no lines live, so this is set just after it, rounded up to
     * the hour. Rounding up is safe: a refund the live path wrote in the
     * hour before is known by its refund id, or, from Stripe, by the running
     * total, and is not written twice.
     */
    public const RECORDED_LIVE_SINCE = '2026-10-28T02:00:00+00:00';

    /**
     * When the discount fix landed: commit 8ecc72c9c, 2026-04-18 20:32:51
     * -0400. A WooCommerce or Easy Digital Downloads sale recorded before it
     * took its discount off twice, so its lines cannot measure a refund. A
     * sale recorded after it adds up to what the order took.
     */
    public const DISCOUNT_FIXED_AT = '2026-04-18T20:32:51-04:00';

    /**
     * Whether a sale recorded then is from before the discount fix. A sale
     * with no date is not assumed to be.
     */
    public static function isBeforeDiscountFix(?\DateTimeInterface $recordedAt): bool
    {
        return $recordedAt !== null && $recordedAt < new \DateTimeImmutable(self::DISCOUNT_FIXED_AT);
    }

    public static function isRefund(string $type): bool
    {
        return $type === self::TYPE;
    }
}
