<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\RenewalTriggered;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Services\TransactionDetailsWireFormat;
use Siren\EventForwarding\Core\Services\TransactionReferenceWireFormat;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\EventForwarding\Core\Services\WirePayloadReader;
use Siren\Mappings\Core\Models\Mapping;

/**
 * Wire format of {@see RenewalTriggered}, sent to `renewal-triggered`.
 *
 *     {
 *       "originalTransaction": { "id": 812, "bindingId": "1042", "bindingType": "wc_order" },
 *       "bindingId": 1310,
 *       "bindingType": "wc_order",
 *       "transactionDetails": [ ...lines, see TransactionDetailsWireFormat... ]
 *     }
 *
 * originalTransaction is the sale the subscription started with, as a
 * reference (see {@see TransactionReferenceWireFormat}). bindingId and
 * bindingType name the renewal payment's record: a WooCommerce or Easy
 * Digital Downloads renewal order (`wc_order`, `edd_order`), a LifterLMS
 * recurring payment (`llms_transaction`), or a North Commerce renewal order
 * (`nc_order`). bindingId is a whole number for the WordPress post and order
 * ids, and text for North Commerce, whose order ids are text such as
 * `or_cm1x4k`. It arrives the way it was sent. A repeat is recognised by the
 * renewal record: one renewal per bindingType and bindingId.
 */
class RenewalTriggeredCodec implements EventCodec
{
    use WithBindingFields;

    public function __construct(
        protected TransactionReferenceWireFormat $transactions,
        protected TransactionDetailsWireFormat $details
    ) {
    }

    public static function getSlug(): string
    {
        return ForwardedEventSlug::RENEWAL_TRIGGERED;
    }

    public static function getEventClass(): string
    {
        return RenewalTriggered::class;
    }

    public function encode(Event $event): array
    {
        $event = $this->expect($event);

        return [
            'originalTransaction' => $this->transactions->encode($event->getOriginalTransaction()),
            'bindingId' => $event->getBindingId(),
            'bindingType' => $event->getBindingDataType(),
            'transactionDetails' => $this->details->encode($event->getTransactionDetails()),
        ];
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['originalTransaction', 'bindingId', 'bindingType', 'transactionDetails']);

        $bindingId = is_int($reader->raw('bindingId'))
            ? $reader->nullableWholeNumber('bindingId', 1)
            : $reader->nullableIdentifier('bindingId', Mapping::EXTERNAL_ID_MAX_LENGTH);
        $bindingType = $reader->nullableText('bindingType', ForwardedBinding::TYPE_MAX_LENGTH);

        if (($bindingId === null) !== ($bindingType === null)) {
            throw $reader->failure('bindingId', 'and bindingType must both be set or both be null');
        }

        $details = $this->details->decode($reader, 'transactionDetails');

        return new RenewalTriggered(
            $this->transactions->decode($reader->object('originalTransaction'), $propertyId),
            $details,
            $bindingId,
            $bindingType === null ? null : ForwardedBinding::qualify($bindingType, $propertyId)
        );
    }

    public function getDedupeKey(Event $event): ?string
    {
        $event = $this->expect($event);

        return $this->bindingKey($event->getBindingDataType(), $event->getBindingId());
    }

    /**
     * @throws \InvalidArgumentException When given another kind of event.
     */
    protected function expect(Event $event): RenewalTriggered
    {
        if (!$event instanceof RenewalTriggered) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . RenewalTriggered::class . ' only.'));
        }

        return $event;
    }
}
