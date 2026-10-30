<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use Siren\Commerce\Events\CouponCreated;
use Siren\Commerce\Events\CouponDeleted;
use Siren\Commerce\Events\CouponUpdated;
use Siren\Commerce\Models\StoreCoupon;
use Siren\WordPress\Integration\Services\PostCouponRecords;

/**
 * Turns WooCommerce's coupon saves, trashes, restores and deletes into
 * Siren's coupon events. WooCommerce's data store hooks fire for the admin
 * screen, the REST API and WP-CLI alike, so every coupon is recorded however
 * it was made. WordPress's own trash and restore hooks catch the coupons the
 * posts screen trashes directly.
 */
class CouponRecordTransformerService
{
    public const INTEGRATION = 'wc';
    public const POST_TYPE = 'shop_coupon';

    public function __construct(protected PostCouponRecords $posts)
    {
    }

    /**
     * @param mixed $couponId
     * @param mixed $coupon
     */
    public function created($couponId, $coupon): ?CouponCreated
    {
        $storeCoupon = $this->couponOf($couponId, $coupon);

        return $storeCoupon === null ? null : new CouponCreated(self::INTEGRATION, $storeCoupon);
    }

    /**
     * @param mixed $couponId
     * @param mixed $coupon
     */
    public function updated($couponId, $coupon): ?CouponUpdated
    {
        $storeCoupon = $this->couponOf($couponId, $coupon);

        return $storeCoupon === null ? null : new CouponUpdated(self::INTEGRATION, $storeCoupon);
    }

    /**
     * WooCommerce trashed or deleted a coupon. After a delete the post is
     * gone, so the event names the coupon by its id alone.
     *
     * @param mixed $couponId
     */
    public function deleted($couponId): ?CouponDeleted
    {
        $id = (int) $couponId;

        if ($id < 1) {
            return null;
        }

        $storeCoupon = $this->posts->fromPost($id, self::POST_TYPE) ?? new StoreCoupon((string) $id);

        return new CouponDeleted(self::INTEGRATION, $storeCoupon);
    }

    /**
     * WordPress trashed a post, which may be a coupon.
     *
     * @param mixed $postId
     */
    public function trashedPost($postId): ?CouponDeleted
    {
        $storeCoupon = $this->posts->fromPost((int) $postId, self::POST_TYPE);

        return $storeCoupon === null ? null : new CouponDeleted(self::INTEGRATION, $storeCoupon);
    }

    /**
     * WordPress restored a post from the trash, which may be a coupon.
     *
     * @param mixed $postId
     */
    public function restoredPost($postId): ?CouponUpdated
    {
        $storeCoupon = $this->posts->fromPost((int) $postId, self::POST_TYPE);

        return $storeCoupon === null ? null : new CouponUpdated(self::INTEGRATION, new StoreCoupon($storeCoupon->platformId, $storeCoupon->code));
    }

    /**
     * @param mixed $couponId
     * @param mixed $coupon
     */
    protected function couponOf($couponId, $coupon): ?StoreCoupon
    {
        $id = (int) $couponId;

        if ($id < 1) {
            return null;
        }

        // A WC_Coupon, read through its code getter.
        $code = is_object($coupon) && method_exists($coupon, 'get_code') ? trim((string) $coupon->get_code()) : '';
        $post = $this->posts->fromPost($id, self::POST_TYPE);

        if ($code === '') {
            return $post;
        }

        return new StoreCoupon((string) $id, $code, '', $post !== null && $post->deleted);
    }
}
