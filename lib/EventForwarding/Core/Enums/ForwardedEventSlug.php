<?php

namespace Siren\EventForwarding\Core\Enums;

/**
 * The slugs a connected site sends Siren events to, as in POST /event/{slug}.
 *
 * Each one has a codec in {@see \Siren\EventForwarding\Core\Codecs} and an
 * ingestion factory in {@see \Siren\Events\Core\Factories\Forwarded}, which
 * Siren Cloud registers. A custom event type cannot take one of these slugs.
 */
final class ForwardedEventSlug
{
    public const SALE_TRIGGERED = 'sale-triggered';
    public const TRANSACTION_COMPLETED = 'transaction-completed';
    public const REFUND_TRIGGERED = 'refund-triggered';
    public const RENEWAL_TRIGGERED = 'renewal-triggered';
    public const LEAD_TRIGGERED = 'lead-triggered';
    public const COUPON_APPLIED = 'coupon-applied';
    public const STUDENT_COMPLETED_LESSON = 'student-completed-lesson';
    public const STUDENT_COMPLETED_COURSE = 'student-completed-course';
    public const ORDER_DISCOUNTS_DETECTED = 'order-discounts-detected';
    public const ORDER_DISCOUNTS_REVERSED = 'order-discounts-reversed';

    /**
     * @return string[]
     */
    public static function all(): array
    {
        return [
            self::SALE_TRIGGERED,
            self::TRANSACTION_COMPLETED,
            self::REFUND_TRIGGERED,
            self::RENEWAL_TRIGGERED,
            self::LEAD_TRIGGERED,
            self::COUPON_APPLIED,
            self::STUDENT_COMPLETED_LESSON,
            self::STUDENT_COMPLETED_COURSE,
            self::ORDER_DISCOUNTS_DETECTED,
            self::ORDER_DISCOUNTS_REVERSED,
        ];
    }
}
