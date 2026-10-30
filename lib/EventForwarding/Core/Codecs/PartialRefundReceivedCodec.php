<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\PartialRefundReceived;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Services\RefundDetailsWireFormat;
use Siren\EventForwarding\Core\Services\TransactionReferenceWireFormat;
use Siren\EventForwarding\Core\Services\WirePayloadReader;

/**
 * Wire format of {@see PartialRefundReceived}, sent to `partial-refund-received`.
 *
 *     {
 *       "transaction": { "id": null, "bindingId": "1042", "bindingType": "wc_order" },
 *       "source": "wc",
 *       "refundedAmount": 2500,
 *       "orderAmount": 11800,
 *       "reason": "WooCommerce refunded part of the order.",
 *       "refund": { "reference": "1077", "amount": 2500, "cumulative": false, "source": "wc", "lines": [ { "lineId": "88", "quantity": 1, "amount": 2000, "sku": null } ] }
 *     }
 *
 * The transaction travels as a reference, see
 * {@see TransactionReferenceWireFormat}, and the refund in the shape
 * {@see RefundDetailsWireFormat} describes. Amounts are whole numbers in
 * minor units, and `refundedAmount`, `orderAmount` and `refund` may be null.
 *
 * One order can be refunded in part many times, so a repeat is recognised
 * by the refund's own id on its transaction. A refund with no id, which a
 * store cannot tell from a second refund of the same amount, is recognised
 * by the sender's event id instead.
 */
class PartialRefundReceivedCodec implements EventCodec
{
    /** The longest source slug the format carries. */
    public const MAX_SOURCE_LENGTH = 64;

    /** The longest reason the format carries. */
    public const MAX_REASON_LENGTH = 255;

    protected RefundDetailsWireFormat $refunds;

    public function __construct(protected TransactionReferenceWireFormat $transactions, ?RefundDetailsWireFormat $refunds = null)
    {
        $this->refunds = $refunds ?? new RefundDetailsWireFormat();
    }

    public static function getSlug(): string
    {
        return ForwardedEventSlug::PARTIAL_REFUND_RECEIVED;
    }

    public static function getEventClass(): string
    {
        return PartialRefundReceived::class;
    }

    public function encode(Event $event): array
    {
        $event = $this->expect($event);

        return [
            'transaction' => $this->transactions->encode($event->getTransaction()),
            'source' => $event->getSource(),
            'refundedAmount' => $event->getRefundedAmount(),
            'orderAmount' => $event->getOrderAmount(),
            'reason' => $event->getReason(),
            'refund' => $this->refunds->encode($event->getRefund()),
        ];
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['transaction', 'source', 'refundedAmount', 'orderAmount', 'reason', 'refund']);

        $refund = $reader->nullableObject('refund');

        return new PartialRefundReceived(
            $this->transactions->decode($reader->object('transaction'), $propertyId),
            $reader->text('source', self::MAX_SOURCE_LENGTH),
            $reader->nullableWholeNumber('refundedAmount'),
            $reader->nullableWholeNumber('orderAmount'),
            $reader->nullableText('reason', self::MAX_REASON_LENGTH, 0) ?? '',
            $refund === null ? null : $this->refunds->decode($refund)
        );
    }

    public function getDedupeKey(Event $event): ?string
    {
        $event = $this->expect($event);
        $refund = $event->getRefund();
        $transaction = 'transaction:' . $event->getTransaction()->getId();

        if ($refund->getReference() !== null) {
            return $transaction . ':refund:' . $refund->getReference();
        }

        // A running total names each new refund by how much has been
        // refunded in all, so a repeat of it carries the same total.
        if ($refund->isCumulative() && $refund->getAmount() !== null) {
            return $transaction . ':refunded:' . $refund->getAmount();
        }

        return null;
    }

    /**
     * @throws \InvalidArgumentException When given another kind of event.
     */
    protected function expect(Event $event): PartialRefundReceived
    {
        if (!$event instanceof PartialRefundReceived) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . PartialRefundReceived::class . ' only.'));
        }

        return $event;
    }
}
