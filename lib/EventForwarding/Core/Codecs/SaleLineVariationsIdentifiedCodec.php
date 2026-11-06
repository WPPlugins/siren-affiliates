<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\SaleLineVariationsIdentified;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\EventForwarding\Core\Services\WirePayloadReader;
use Siren\Mappings\Core\Models\Mapping;
use Siren\StoreRecords\Core\Support\StoreIdentityFields;
use Siren\Transactions\Core\Models\TransactionDetail;

/**
 * Wire format of {@see SaleLineVariationsIdentified}, sent to
 * `sale-line-variations-identified`:
 *
 *     {
 *       "bindingType": "wc_order",
 *       "bindingId": "1042",
 *       "lines": [{ "lineId": "88", "productId": "618", "variationId": "1310", "name": "Siren - basic" }]
 *     }
 *
 * Siren Cloud reads the order type as the sender's Property's, whatever the
 * sender says. Moving a line to its variation a second time changes nothing,
 * so a repeat is recognised by the sender's event id only.
 */
final class SaleLineVariationsIdentifiedCodec implements EventCodec
{
    /** The most lines one order may name. */
    public const MAX_LINES = 500;

    public static function getSlug(): string
    {
        return ForwardedEventSlug::SALE_LINE_VARIATIONS_IDENTIFIED;
    }

    public static function getEventClass(): string
    {
        return SaleLineVariationsIdentified::class;
    }

    public function encode(Event $event): array
    {
        $event = $this->expect($event);

        return [
            'bindingType' => $event->getBindingType(),
            'bindingId' => $event->getBindingId(),
            'lines' => array_map(static fn(array $line): array => [
                'lineId' => $line['lineId'],
                'productId' => $line['productId'],
                'variationId' => $line['variationId'],
                // An order line's name has no length limit in WooCommerce. It
                // only breaks ties, so a long one is cut, never refused.
                'name' => mb_substr($line['name'], 0, TransactionDetail::TEXT_MAX_LENGTH),
            ], $event->getLines()),
        ];
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['bindingType', 'bindingId', 'lines']);
        $lines = [];

        foreach ($reader->listOfObjects('lines', self::MAX_LINES) as $line) {
            $line->refuseUnknown(['lineId', 'productId', 'variationId', 'name']);
            $lines[] = [
                'lineId' => (string) $line->nullableIdentifier('lineId', StoreIdentityFields::PLATFORM_ID_LENGTH),
                'productId' => $line->identifier('productId', StoreIdentityFields::PLATFORM_ID_LENGTH),
                'variationId' => $line->identifier('variationId', StoreIdentityFields::PLATFORM_ID_LENGTH),
                'name' => (string) $line->nullableText('name', TransactionDetail::TEXT_MAX_LENGTH, 0),
            ];
        }

        return new SaleLineVariationsIdentified(
            ForwardedBinding::qualify($reader->text('bindingType', ForwardedBinding::TYPE_MAX_LENGTH), $propertyId),
            $reader->identifier('bindingId', Mapping::EXTERNAL_ID_MAX_LENGTH),
            $lines
        );
    }

    public function getDedupeKey(Event $event): ?string
    {
        return null;
    }

    private function expect(Event $event): SaleLineVariationsIdentified
    {
        if (!$event instanceof SaleLineVariationsIdentified) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . SaleLineVariationsIdentified::class . ' only.'));
        }

        return $event;
    }
}
