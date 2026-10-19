<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\RefundTriggered;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Services\TransactionReferenceWireFormat;
use Siren\EventForwarding\Core\Services\WirePayloadReader;

/**
 * Wire format of {@see RefundTriggered}, sent to `refund-triggered`.
 *
 *     { "transaction": { "id": 812, "bindingId": "1042", "bindingType": "wc_order" } }
 *
 * The transaction travels as a reference, see
 * {@see TransactionReferenceWireFormat}. A repeat is recognised by the
 * transaction: a refund cancels the whole transaction, so it happens once.
 * WooCommerce raises it again when a refunded order is later trashed, and
 * that second one changes nothing.
 */
class RefundTriggeredCodec implements EventCodec
{
    public function __construct(protected TransactionReferenceWireFormat $transactions)
    {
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

        return ['transaction' => $this->transactions->encode($event->getTransaction())];
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['transaction']);

        return new RefundTriggered($this->transactions->decode($reader->object('transaction'), $propertyId));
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
