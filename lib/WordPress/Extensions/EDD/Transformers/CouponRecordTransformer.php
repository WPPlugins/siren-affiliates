<?php

namespace Siren\WordPress\Extensions\EDD\Transformers;

use Siren\Commerce\Events\CouponCreated;
use Siren\Commerce\Events\CouponDeleted;
use Siren\Commerce\Events\CouponUpdated;
use Siren\Commerce\Models\StoreCoupon;

/**
 * Turns Easy Digital Downloads' discount saves and deletes into Siren's
 * coupon events. A rename is an update of the same discount, so the record
 * follows it by the discount's id.
 */
class CouponRecordTransformer
{
    public const INTEGRATION = 'edd';

    /**
     * @param mixed $args
     * @param mixed $discountId
     */
    public function created($args, $discountId): ?CouponCreated
    {
        $coupon = $this->couponOf((int) $discountId);

        return $coupon === null ? null : new CouponCreated(self::INTEGRATION, $coupon);
    }

    /**
     * @param mixed $args
     * @param mixed $discountId
     */
    public function updated($args, $discountId): ?CouponUpdated
    {
        $coupon = $this->couponOf((int) $discountId);

        return $coupon === null ? null : new CouponUpdated(self::INTEGRATION, $coupon);
    }

    /**
     * The discount is gone by now, so the event names it by its id alone.
     *
     * @param mixed $discountId
     */
    public function deleted($discountId): ?CouponDeleted
    {
        $id = (int) $discountId;

        return $id < 1 ? null : new CouponDeleted(self::INTEGRATION, new StoreCoupon((string) $id));
    }

    /**
     * One page of the store's discounts, oldest first.
     *
     * @param int<0, max> $offset
     * @param int<1, max> $limit
     * @return list<StoreCoupon>
     */
    public function page(int $offset, int $limit): array
    {
        if (!function_exists('edd_get_discounts')) {
            return [];
        }

        $discounts = edd_get_discounts(['number' => $limit, 'offset' => $offset, 'orderby' => 'id', 'order' => 'ASC']);
        $coupons = [];

        foreach (is_array($discounts) ? $discounts : [] as $discount) {
            $id = is_object($discount) && isset($discount->id) ? (int) $discount->id : 0;

            if ($id > 0) {
                $coupons[] = new StoreCoupon((string) $id, trim((string) ($discount->code ?? '')));
            }
        }

        return $coupons;
    }

    protected function couponOf(int $discountId): ?StoreCoupon
    {
        if ($discountId < 1 || !function_exists('edd_get_discount')) {
            return null;
        }

        // An EDD_Discount, read by its public code.
        $discount = edd_get_discount($discountId);
        $code = is_object($discount) && isset($discount->code) ? trim((string) $discount->code) : '';

        return $code === '' ? null : new StoreCoupon((string) $discountId, $code);
    }
}
