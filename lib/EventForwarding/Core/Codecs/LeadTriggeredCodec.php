<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\LeadTriggered;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Interfaces\TrackingTokenResolver;
use Siren\EventForwarding\Core\Services\WirePayloadReader;

/**
 * Wire format of {@see LeadTriggered}, sent to `lead-triggered`.
 *
 *     {
 *       "opportunityId": 381,
 *       "source": "gf",
 *       "bindingId": "4-1187",
 *       "bindingType": "gf_form"
 *     }
 *
 * A connected site sends `trackingToken` in place of `opportunityId`, see
 * {@see WithTrackingFields}. bindingId and bindingType name the form entry and are both set or both
 * null. A repeat is recognised by the entry: one lead per bindingType and
 * bindingId. A lead with no entry is recognised by the sender's event id.
 */
class LeadTriggeredCodec implements EventCodec
{
    use WithBindingFields;
    use WithTrackingFields;

    public function __construct(protected TrackingTokenResolver $tokens)
    {
    }

    public static function getSlug(): string
    {
        return ForwardedEventSlug::LEAD_TRIGGERED;
    }

    public static function getEventClass(): string
    {
        return LeadTriggered::class;
    }

    public function encode(Event $event): array
    {
        $event = $this->expect($event);

        return [
            'opportunityId' => $event->getOpportunityId(),
            'source' => $event->getSource(),
            'bindingId' => $event->getBindingId(),
            'bindingType' => $event->getBindingDataType(),
        ];
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['opportunityId', 'trackingToken', 'source', 'bindingId', 'bindingType']);
        [$bindingId, $bindingType] = $this->readBinding($reader, $propertyId);

        return new LeadTriggered(
            $this->readOpportunityId($reader, $this->tokens, $propertyId),
            $reader->text('source', self::SOURCE_MAX_LENGTH),
            $bindingId,
            $bindingType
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
    protected function expect(Event $event): LeadTriggered
    {
        if (!$event instanceof LeadTriggered) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . LeadTriggered::class . ' only.'));
        }

        return $event;
    }
}
