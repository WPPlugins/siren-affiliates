<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\CouponCreated;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Services\WirePayloadReader;

/**
 * A store made a coupon. A connected site sends it so Siren Cloud keeps the
 * site's coupon records, at the site's own Property. See
 * {@see StoreCouponWire} for the wire format.
 */
class CouponCreatedCodec extends StoreCouponWire
{
    public static function getSlug(): string
    {
        return ForwardedEventSlug::COUPON_CREATED;
    }

    public static function getEventClass(): string
    {
        return CouponCreated::class;
    }

    public function encode(Event $event): array
    {
        if (!$event instanceof CouponCreated) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . CouponCreated::class . ' only.'));
        }

        return ['integration' => $event->integration, ...self::couponToWire($event->coupon), 'changedAt' => $event->changedAt->getTimestamp()];
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['integration', 'platformId', 'code', 'bindingCode', 'deleted', 'changedAt']);

        return new CouponCreated(self::readIntegration($reader), self::couponFromWire($reader), self::readChangedAt($reader), $propertyId);
    }
}
