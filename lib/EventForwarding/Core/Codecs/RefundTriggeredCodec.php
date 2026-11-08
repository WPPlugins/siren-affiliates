<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\RefundTriggered;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\Commerce\Models\RefundDetails;
use Siren\EventForwarding\Core\Interfaces\CarriesOptionalFields;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Services\RefundDetailsWireFormat;
use Siren\EventForwarding\Core\Services\TransactionReferenceWireFormat;
use Siren\EventForwarding\Core\Services\WirePayloadReader;

/**
 * Wire format of {@see RefundTriggered}, sent to `refund-triggered`.
 *
 *     {
 *       "transaction": { "id": 812, "bindingId": "1042", "bindingType": "wc_order" },
 *       "refund": { "reference": "1077", "amount": null, "cumulative": false, "source": "wc", "lines": [] }
 *     }
 *
 * The transaction travels as a reference, see
 * {@see TransactionReferenceWireFormat}. `refund` is optional and carries
 * what the store said about the refund, such as its id, in the shape
 * {@see RefundDetailsWireFormat} describes. A site that sends no `refund`
 * is read as before. A repeat is recognised by the transaction: a refund of
 * the whole order cancels the whole transaction, so it happens once.
 * WooCommerce raises it again when a refunded order is later trashed, and
 * that second one changes nothing.
 *
 * How the order ended travels as `refundKind` in the envelope's `optional`
 * object, one of {@see RefundDetails::KINDS}, so a Siren Cloud that does not
 * know it still records the refund. See {@see CarriesOptionalFields}.
 */
class RefundTriggeredCodec implements EventCodec, CarriesOptionalFields
{
    protected RefundDetailsWireFormat $refunds;

    public function __construct(protected TransactionReferenceWireFormat $transactions, ?RefundDetailsWireFormat $refunds = null)
    {
        $this->refunds = $refunds ?? new RefundDetailsWireFormat();
    }

    public static function getSlug(): string
    {
        return ForwardedEventSlug::REFUND_TRIGGERED;
    }

    public static function getEventClass(): string
    {
        return RefundTriggered::class;
    }

    public function encode(Event $event): array
    {
        $event = $this->expect($event);
        $data = ['transaction' => $this->transactions->encode($event->getTransaction())];

        if ($event->getRefund() !== null) {
            $data['refund'] = $this->refunds->encode($event->getRefund());
        }

        return $data;
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['transaction', 'refund']);

        $refund = $reader->nullableObject('refund');

        return new RefundTriggered(
            $this->transactions->decode($reader->object('transaction'), $propertyId),
            $refund === null ? null : $this->refunds->decode($refund)
        );
    }

    /**
     * @return array{refundKind?: string}
     */
    public function encodeOptional(Event $event): array
    {
        $kind = $this->expect($event)->getRefund()?->getKind();

        return $kind === null ? [] : ['refundKind' => $kind];
    }

    public function applyOptional(Event $event, array $optional): Event
    {
        $event = $this->expect($event);
        $kind = $optional['refundKind'] ?? null;
        $refund = $event->getRefund();

        if ($refund === null || !in_array($kind, RefundDetails::KINDS, true)) {
            return $event;
        }

        return new RefundTriggered($event->getTransaction(), $refund->withKind($kind));
    }

    public function getDedupeKey(Event $event): ?string
    {
        $event = $this->expect($event);

        return 'transaction:' . $event->getTransaction()->getId();
    }

    /**
     * @throws \InvalidArgumentException When given another kind of event.
     */
    protected function expect(Event $event): RefundTriggered
    {
        if (!$event instanceof RefundTriggered) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . RefundTriggered::class . ' only.'));
        }

        return $event;
    }
}
