<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\OrderDiscountsDetected;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Services\WirePayloadReader;use Siren\EventForwarding\Core\Services\ForwardedBinding;


/**
 * Wire format of {@see OrderDiscountsDetected}, sent to `order-discounts-detected`.
 *
 *     {
 *       "userId": 55,
 *       "platformReference": "WooCommerce order #1042",
 *       "discounts": [ { "currency": "STORE", "dollarAmount": 12.5 } ],
 *       "holdToken": "c0ffee12"
 *     }
 *
 * holdToken names the checkout session whose credit holds the debit settles,
 * or is null. The other fields, and how a repeat is recognised, are
 * described in {@see WithDiscountFields}.
 */
class OrderDiscountsDetectedCodec implements EventCodec
{
    use WithDiscountFields;

    public static function getSlug(): string
    {
        return ForwardedEventSlug::ORDER_DISCOUNTS_DETECTED;
    }

    public static function getEventClass(): string
    {
        return OrderDiscountsDetected::class;
    }

    public function encode(Event $event): array
    {
        $event = $this->expect($event);

        return [
            'userId' => $event->getUserId(),
            'platformReference' => ForwardedBinding::unqualify($event->getPlatformReference()),
            'discounts' => $this->encodeDiscounts($event->getDiscounts()),
            'holdToken' => $event->getHoldToken(),
        ];
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['userId', 'platformReference', 'discounts', 'holdToken']);

        return new OrderDiscountsDetected(
            $reader->wholeNumber('userId', 0),
            $this->readReference($reader, $propertyId),
            $this->decodeDiscounts($reader),
            $reader->nullableText('holdToken', self::DISCOUNT_TEXT_MAX_LENGTH),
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
    protected function expect(Event $event): OrderDiscountsDetected
    {
        if (!$event instanceof OrderDiscountsDetected) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . OrderDiscountsDetected::class . ' only.'));
        }

        return $event;
    }
}
