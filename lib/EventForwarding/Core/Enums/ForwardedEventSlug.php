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
    public const PARTIAL_REFUND_RECEIVED = 'partial-refund-received';
    public const RENEWAL_TRIGGERED = 'renewal-triggered';
    public const LEAD_TRIGGERED = 'lead-triggered';
    public const BLOG_POST_VISITED = 'blog-post-visited';
    public const COUPON_APPLIED = 'coupon-applied';
    public const STUDENT_COMPLETED_LESSON = 'student-completed-lesson';
    public const STUDENT_COMPLETED_COURSE = 'student-completed-course';
    public const ORDER_DISCOUNTS_DETECTED = 'order-discounts-detected';
    public const ORDER_DISCOUNTS_REVERSED = 'order-discounts-reversed';
    public const CUSTOMER_IDENTIFIED = 'customer-identified';
    public const EARLIER_SALE_CUSTOMER_IDENTIFIED = 'earlier-sale-customer-identified';
    public const EARLIER_ORDER_REFUNDS_FOUND = 'earlier-order-refunds-found';
    public const EARLIER_SALE_COUPONS_IDENTIFIED = 'earlier-sale-coupons-identified';
    public const SALE_LINE_VARIATIONS_IDENTIFIED = 'sale-line-variations-identified';
    public const CUSTOMER_CREATED = 'customer-created';
    public const CUSTOMER_UPDATED = 'customer-updated';
    public const CUSTOMER_DELETED = 'customer-deleted';
    public const COUPON_CREATED = 'coupon-created';
    public const COUPON_UPDATED = 'coupon-updated';
    public const COUPON_DELETED = 'coupon-deleted';
    public const COUPONS_IMPORTED = 'coupons-imported';
    public const PRODUCT_CREATED = 'product-created';
    public const PRODUCT_UPDATED = 'product-updated';
    public const PRODUCT_DELETED = 'product-deleted';
    public const PRODUCTS_IMPORTED = 'products-imported';

    /**
     * @return string[]
     */
    public static function all(): array
    {
        return [
            self::SALE_TRIGGERED,
            self::TRANSACTION_COMPLETED,
            self::REFUND_TRIGGERED,
            self::PARTIAL_REFUND_RECEIVED,
            self::RENEWAL_TRIGGERED,
            self::LEAD_TRIGGERED,
            self::BLOG_POST_VISITED,
            self::COUPON_APPLIED,
            self::STUDENT_COMPLETED_LESSON,
            self::STUDENT_COMPLETED_COURSE,
            self::ORDER_DISCOUNTS_DETECTED,
            self::ORDER_DISCOUNTS_REVERSED,
            self::CUSTOMER_IDENTIFIED,
            self::EARLIER_SALE_CUSTOMER_IDENTIFIED,
            self::EARLIER_ORDER_REFUNDS_FOUND,
            self::EARLIER_SALE_COUPONS_IDENTIFIED,
            self::SALE_LINE_VARIATIONS_IDENTIFIED,
            self::CUSTOMER_CREATED,
            self::CUSTOMER_UPDATED,
            self::CUSTOMER_DELETED,
            self::COUPON_CREATED,
            self::COUPON_UPDATED,
            self::COUPON_DELETED,
            self::COUPONS_IMPORTED,
            self::PRODUCT_CREATED,
            self::PRODUCT_UPDATED,
            self::PRODUCT_DELETED,
            self::PRODUCTS_IMPORTED,
        ];
    }
}
