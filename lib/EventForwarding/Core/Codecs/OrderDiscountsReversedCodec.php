<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\OrderDiscountsReversed;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Services\WirePayloadReader;use Siren\EventForwarding\Core\Services\ForwardedBinding;


/**
 * Wire format of {@see OrderDiscountsReversed}, sent to `order-discounts-reversed`.
 *
 *     {
 *       "userId": 55,
 *       "platformReference": "WooCommerce order #1042",
 *       "discounts": [ { "currency": "STORE", "dollarAmount": 12.5 } ]
 *     }
 *
 * The fields, and how a repeat is recognised, are described in
 * {@see WithDiscountFields}.
 */
class OrderDiscountsReversedCodec implements EventCodec
{
    use WithDiscountFields;

    public static function getSlug(): string
    {
        return ForwardedEventSlug::ORDER_DISCOUNTS_REVERSED;
    }

    public static function getEventClass(): string
    {
        return OrderDiscountsReversed::class;
    }

    public function encode(Event $event): array
    {
        $event = $this->expect($event);

        return [
            'userId' => $event->getUserId(),
            'platformReference' => ForwardedBinding::unqualify($event->getPlatformReference()),
            'discounts' => $this->encodeDiscounts($event->getDiscounts()),
        ];
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['userId', 'platformReference', 'discounts']);

        return new OrderDiscountsReversed(
            $reader->wholeNumber('userId', 0),
            $this->readReference($reader, $propertyId),
            $this->decodeDiscounts($reader),
            ForwardedBinding::userType($propertyId)
        );
    }

    public function getDedupeKey(Event $event): ?string
    {
        return null;
    }

    /**
     * @throws \InvalidArgumentException When given another kind of event.
     */
    protected function expect(Event $event): OrderDiscountsReversed
    {
        if (!$event instanceof OrderDiscountsReversed) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . OrderDiscountsReversed::class . ' only.'));
        }

        return $event;
    }
}
