<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\EarlierSaleCouponsIdentified;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\EventForwarding\Core\Services\WirePayloadReader;
use Siren\Mappings\Core\Models\Mapping;

/**
 * Wire format for the coupon codes a moved store's connector read from an
 * earlier order.
 *
 * The order type is qualified with the sending site's Property, so Siren
 * Cloud finds the moved sale by its `wc_order@property:N` mapping. A payload
 * with no sending Property, or an order type already qualified, is refused,
 * so one site never names another's sale. A code
 * that is not text of 1 to {@see SaleTriggeredCodec::CODE_MAX_LENGTH}
 * characters refuses the payload, and a code repeated in another case is
 * kept once.
 */
final class EarlierSaleCouponsIdentifiedCodec implements EventCodec
{
    /** The most codes one order sends. */
    public const MAX_CODES = 100;

    public static function getSlug(): string
    {
        return ForwardedEventSlug::EARLIER_SALE_COUPONS_IDENTIFIED;
    }

    public static function getEventClass(): string
    {
        return EarlierSaleCouponsIdentified::class;
    }

    public function encode(Event $event): array
    {
        $event = $this->expect($event);

        return [
            'bindingType' => $event->getBindingType(),
            'bindingId' => $event->getBindingId(),
            'codes' => $event->getCodes(),
        ];
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['bindingType', 'bindingId', 'codes']);

        // Only a connected site sends this, and the moved sale is found
        // under that site's Property alone.
        if ($propertyId === null) {
            throw $reader->failure('bindingType', 'needs the Property of the site that sent it');
        }

        $bindingType = $reader->text('bindingType', ForwardedBinding::TYPE_MAX_LENGTH);

        if (str_contains($bindingType, '@')) {
            throw $reader->failure('bindingType', 'must be the plain order type the site records');
        }

        $codes = [];

        foreach ($reader->list('codes', self::MAX_CODES) as $code) {
            if (!is_string($code) || trim($code) === '' || mb_strlen(trim($code)) > SaleTriggeredCodec::CODE_MAX_LENGTH) {
                throw $reader->failure('codes', 'must each be text of 1 to ' . SaleTriggeredCodec::CODE_MAX_LENGTH . ' characters');
            }

            $codes[mb_strtolower(trim($code))] ??= trim($code);
        }

        return new EarlierSaleCouponsIdentified(
            ForwardedBinding::qualify($bindingType, $propertyId),
            $reader->identifier('bindingId', Mapping::EXTERNAL_ID_MAX_LENGTH),
            array_values($codes)
        );
    }

    /**
     * None: the same order is rightly sent again after one of its codes gets
     * a holder, so each delivery is told apart by its event id. The listener
     * and the coupon uses' unique key keep a sale to one use per store copy.
     */
    public function getDedupeKey(Event $event): ?string
    {
        $this->expect($event);

        return null;
    }

    private function expect(Event $event): EarlierSaleCouponsIdentified
    {
        if (!$event instanceof EarlierSaleCouponsIdentified) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . EarlierSaleCouponsIdentified::class . ' only.'));
        }

        return $event;
    }
}
