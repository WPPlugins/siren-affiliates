<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\EarlierOrderRefundsFound;
use Siren\Commerce\Models\EarlierRefund;
use Siren\Commerce\Models\OrderLineReference;
use Siren\Commerce\Models\OrderRefundHistory;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\EventForwarding\Core\Services\RefundDetailsWireFormat;
use Siren\EventForwarding\Core\Services\WirePayloadReader;
use Siren\Mappings\Core\Models\Mapping;

/**
 * Wire format of {@see EarlierOrderRefundsFound}, sent to `earlier-order-refunds-found`.
 *
 *     {
 *       "bindingType": "wc_order",
 *       "bindingId": "1042",
 *       "refunds": [
 *         { "refundedAt": "2026-09-14T10:02:00+00:00", "refund": { "reference": "1077", "amount": 2500, "cumulative": false, "source": "wc", "lines": [ { "lineId": "88", "quantity": 1, "amount": 2500, "sku": "HAT" } ] } }
 *       ],
 *       "lines": [ { "lineId": "88", "kind": "product", "name": "Hat", "sku": "HAT", "productId": "15" } ]
 *     }
 *
 * Refunds are oldest first, each in the shape {@see RefundDetailsWireFormat}
 * describes, with the date the store made it. The lines are the order's
 * own, by the ids its refunds name them by.
 *
 * An order's earlier refunds are sent once, so a repeat is recognised by
 * the order.
 */
final class EarlierOrderRefundsFoundCodec implements EventCodec
{
    /** The most refunds, or order lines, one order carries. */
    public const MAX_ITEMS = 500;

    /** The longest line name or SKU the format carries. */
    public const MAX_TEXT_LENGTH = 255;

    private RefundDetailsWireFormat $refunds;

    public function __construct(?RefundDetailsWireFormat $refunds = null)
    {
        $this->refunds = $refunds ?? new RefundDetailsWireFormat();
    }

    public static function getSlug(): string
    {
        return ForwardedEventSlug::EARLIER_ORDER_REFUNDS_FOUND;
    }

    public static function getEventClass(): string
    {
        return EarlierOrderRefundsFound::class;
    }

    public function encode(Event $event): array
    {
        $event = $this->expect($event);

        return [
            'bindingType' => $event->getBindingType(),
            'bindingId' => $event->getBindingId(),
            'refunds' => array_map(fn(EarlierRefund $refund) => [
                'refundedAt' => $refund->getRefundedAt()?->format(DATE_ATOM),
                'refund' => $this->refunds->encode($refund->getDetails()),
            ], $event->getHistory()->getRefunds()),
            // Names and SKUs are cut to what the format carries, so a long
            // product name never gets the whole order refused.
            'lines' => array_map(fn(OrderLineReference $line) => [
                'lineId' => $line->getLineId(),
                'kind' => $line->getKind(),
                'name' => mb_substr($line->getName(), 0, self::MAX_TEXT_LENGTH),
                'sku' => $line->getSku() === null ? null : mb_substr($line->getSku(), 0, self::MAX_TEXT_LENGTH),
                'productId' => $line->getProductId(),
            ], $event->getHistory()->getLines()),
        ];
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['bindingType', 'bindingId', 'refunds', 'lines']);
        $refunds = [];
        $lines = [];

        foreach ($reader->has('refunds') ? $reader->listOfObjects('refunds', self::MAX_ITEMS) : [] as $item) {
            $item->refuseUnknown(['refundedAt', 'refund']);
            $at = $item->nullableText('refundedAt', 64);
            $when = $at === null ? null : \DateTimeImmutable::createFromFormat(DATE_ATOM, $at);

            if ($when === false) {
                throw $item->failure('refundedAt', 'must be a date and time in ATOM format');
            }

            $refunds[] = new EarlierRefund($this->refunds->decode($item->object('refund')), $when);
        }

        foreach ($reader->has('lines') ? $reader->listOfObjects('lines', self::MAX_ITEMS) : [] as $item) {
            $item->refuseUnknown(['lineId', 'kind', 'name', 'sku', 'productId']);
            $kind = $item->text('kind', 16);

            if (!in_array($kind, [OrderLineReference::PRODUCT, OrderLineReference::SHIPPING, OrderLineReference::FEE], true)) {
                throw $item->failure('kind', 'must be product, shipping or fee');
            }

            $lines[] = new OrderLineReference(
                $item->identifier('lineId', RefundDetailsWireFormat::MAX_REFERENCE_LENGTH),
                $kind,
                $item->nullableText('name', self::MAX_TEXT_LENGTH, 0) ?? '',
                $item->nullableText('sku', self::MAX_TEXT_LENGTH),
                $item->nullableIdentifier('productId', RefundDetailsWireFormat::MAX_REFERENCE_LENGTH)
            );
        }

        return new EarlierOrderRefundsFound(
            ForwardedBinding::qualify($reader->text('bindingType', ForwardedBinding::TYPE_MAX_LENGTH), $propertyId),
            $reader->identifier('bindingId', Mapping::EXTERNAL_ID_MAX_LENGTH),
            new OrderRefundHistory($refunds, $lines)
        );
    }

    public function getDedupeKey(Event $event): string
    {
        $event = $this->expect($event);

        return 'earlier-refunds:' . $event->getBindingType() . ':' . $event->getBindingId();
    }

    private function expect(Event $event): EarlierOrderRefundsFound
    {
        if (!$event instanceof EarlierOrderRefundsFound) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . EarlierOrderRefundsFound::class . ' only.'));
        }

        return $event;
    }
}
