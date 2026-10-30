<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\CouponsImported;
use Siren\Commerce\Models\StoreCoupon;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Services\WirePayloadReader;

/**
 * One page of a store's existing coupons, as a connected site's rebuild read
 * them, up to {@see MAX_COUPONS}:
 * ```
 * {"integration": "wc", "coupons": [{"platformId": "881", "code": "SAVE20", "bindingCode": "", "deleted": false}], "changedAt": 1760000000}
 * ```
 */
class CouponsImportedCodec extends StoreCouponWire
{
    public const MAX_COUPONS = 100;

    public static function getSlug(): string
    {
        return ForwardedEventSlug::COUPONS_IMPORTED;
    }

    public static function getEventClass(): string
    {
        return CouponsImported::class;
    }

    public function encode(Event $event): array
    {
        if (!$event instanceof CouponsImported) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . CouponsImported::class . ' only.'));
        }

        return [
            'integration' => $event->integration,
            'coupons' => array_map(fn (StoreCoupon $coupon) => self::couponToWire($coupon), array_slice($event->coupons, 0, self::MAX_COUPONS)),
            'changedAt' => $event->changedAt->getTimestamp(),
        ];
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['integration', 'coupons', 'changedAt']);

        $coupons = [];
        foreach ($reader->listOfObjects('coupons', self::MAX_COUPONS) as $coupon) {
            $coupon->refuseUnknown(['platformId', 'code', 'bindingCode', 'deleted']);
            $coupons[] = self::couponFromWire($coupon);
        }

        return new CouponsImported(self::readIntegration($reader), $coupons, self::readChangedAt($reader), $propertyId);
    }
}
