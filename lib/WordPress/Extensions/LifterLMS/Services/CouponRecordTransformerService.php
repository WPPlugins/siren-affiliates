<?php

namespace Siren\WordPress\Extensions\LifterLMS\Services;

use Siren\Commerce\Events\CouponCreated;
use Siren\Commerce\Events\CouponDeleted;
use Siren\Commerce\Events\CouponUpdated;
use Siren\Commerce\Models\StoreCoupon;
use Siren\WordPress\Integration\Services\PostCouponRecords;

/**
 * Turns LifterLMS coupon saves into Siren's coupon events. A LifterLMS coupon
 * is an `llms_coupon` post whose title is its code. Saving it covers a new
 * coupon, a rename, a trash and a restore, since each saves the post. A
 * permanent delete is the post's delete.
 */
class CouponRecordTransformerService
{
    public const INTEGRATION = 'llms';
    public const POST_TYPE = 'llms_coupon';

    public function __construct(protected PostCouponRecords $posts)
    {
    }

    /**
     * @param mixed $postId
     * @param mixed $post
     * @param mixed $update Whether the post existed before this save.
     */
    public function saved($postId, $post, $update): CouponCreated|CouponUpdated|null
    {
        $coupon = $this->posts->fromPost((int) $postId, self::POST_TYPE);

        if ($coupon === null || $coupon->code === '') {
            return null;
        }

        return $update ? new CouponUpdated(self::INTEGRATION, $coupon) : new CouponCreated(self::INTEGRATION, $coupon);
    }

    /**
     * @param mixed $postId
     */
    public function deleted($postId): ?CouponDeleted
    {
        $coupon = $this->posts->fromPost((int) $postId, self::POST_TYPE);

        return $coupon === null ? null : new CouponDeleted(self::INTEGRATION, new StoreCoupon($coupon->platformId, $coupon->code, '', true));
    }
}
