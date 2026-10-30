<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Transformers;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Commerce\Events\CouponCreated;
use Siren\Commerce\Events\CouponDeleted;
use Siren\Commerce\Events\CouponUpdated;
use Siren\Commerce\Models\StoreCoupon;

/**
 * Turns North Commerce's coupon saves and deletes into Siren's coupon events.
 * A North Commerce coupon's name is its code.
 *
 * North Commerce says which coupon an update changes only in the request it
 * is about to save, so the update is read from that request. A create names
 * the coupon in the data it saved, and a delete names it by its id.
 */
class CouponRecordTransformer
{
    public const INTEGRATION = 'nc';

    /**
     * @param mixed $couponData The saved coupon.
     */
    public function created($couponData): ?CouponCreated
    {
        if (!is_array($couponData)) {
            return null;
        }

        $code = trim((string) (Arr::get($couponData, 'name') ?? ''));
        $id = (string) (Arr::get($couponData, 'id') ?? Arr::get($couponData, 'coupon_id') ?? '');

        return $code === '' ? null : new CouponCreated(self::INTEGRATION, new StoreCoupon(trim($id), $code));
    }

    /**
     * @param mixed $request The update request, a WP_REST_Request.
     */
    public function updated($request): ?CouponUpdated
    {
        if (!is_object($request) || !method_exists($request, 'get_json_params')) {
            return null;
        }

        $params = $request->get_json_params();
        $id = is_array($params) ? trim((string) ($params['coupon_id'] ?? '')) : '';
        $code = is_array($params) ? trim((string) ($params['coupon_name'] ?? '')) : '';

        return $id === '' || $code === '' ? null : new CouponUpdated(self::INTEGRATION, new StoreCoupon($id, $code));
    }

    /**
     * @param mixed $couponId
     */
    public function deleted($couponId): ?CouponDeleted
    {
        $id = trim((string) (is_scalar($couponId) ? $couponId : ''));

        return $id === '' ? null : new CouponDeleted(self::INTEGRATION, new StoreCoupon($id));
    }
}
