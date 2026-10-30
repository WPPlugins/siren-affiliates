<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\CouponUpdated;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Services\WirePayloadReader;

/**
 * A store changed a coupon: a rename, or a restore from the trash. A connected site sends it so Siren Cloud keeps the
 * site's coupon records, at the site's own Property. See
 * {@see StoreCouponWire} for the wire format.
 */
class CouponUpdatedCodec extends StoreCouponWire
{
    public static function getSlug(): string
    {
        return ForwardedEventSlug::COUPON_UPDATED;
    }

    public static function getEventClass(): string
    {
        return CouponUpdated::class;
    }

    public function encode(Event $event): array
    {
        if (!$event instanceof CouponUpdated) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . CouponUpdated::class . ' only.'));
        }

        return ['integration' => $event->integration, ...self::couponToWire($event->coupon), 'changedAt' => $event->changedAt->getTimestamp()];
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['integration', 'platformId', 'code', 'bindingCode', 'deleted', 'changedAt']);

        return new CouponUpdated(self::readIntegration($reader), self::couponFromWire($reader), self::readChangedAt($reader), $propertyId);
    }
}
