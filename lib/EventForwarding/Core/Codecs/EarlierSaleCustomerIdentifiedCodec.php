<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\EarlierSaleCustomerIdentified;
use Siren\Commerce\Models\CustomerFact;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Services\ForwardedBinding;
use Siren\EventForwarding\Core\Services\WirePayloadReader;
use Siren\Mappings\Core\Models\Mapping;

/** Wire format for a customer read from an order after its sale was copied. */
final class EarlierSaleCustomerIdentifiedCodec implements EventCodec
{
    public static function getSlug(): string { return ForwardedEventSlug::EARLIER_SALE_CUSTOMER_IDENTIFIED; }
    public static function getEventClass(): string { return EarlierSaleCustomerIdentified::class; }

    public function encode(Event $event): array
    {
        $event = $this->expect($event);
        $fact = $event->getFact();

        return array_filter([
            'bindingType' => $event->getBindingType(),
            'bindingId' => $event->getBindingId(),
            'integration' => $fact->getIntegration(),
            'platformId' => $fact->getPlatformId(),
            'emailHash' => $fact->getEmailHash(),
            'emailKeyId' => $fact->getEmailKeyId(),
            'name' => $fact->getName(),
            'changedAt' => $fact->getChangedAt()->format(DATE_ATOM),
        ], static fn($value): bool => $value !== null);
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['bindingType', 'bindingId', 'integration', 'platformId', 'emailHash', 'emailKeyId', 'name', 'changedAt']);
        $hash = $reader->nullableText('emailHash', 64, 64);
        if ($hash !== null && preg_match('/^[a-f0-9]{64}\z/', $hash) !== 1) {
            throw $reader->failure('emailHash', 'must be the keyed hash of the email, never the email');
        }
        $changed = $reader->nullableText('changedAt', 64);
        $when = $changed === null ? null : \DateTime::createFromFormat(DATE_ATOM, $changed);
        if ($changed !== null && $when === false) {
            throw $reader->failure('changedAt', 'must be a date and time in ATOM format');
        }

        return new EarlierSaleCustomerIdentified(
            ForwardedBinding::qualify($reader->text('bindingType', ForwardedBinding::TYPE_MAX_LENGTH), $propertyId),
            $reader->identifier('bindingId', Mapping::EXTERNAL_ID_MAX_LENGTH),
            new CustomerFact(
                $reader->text('integration', 50),
                $reader->nullableText('platformId', 191),
                $hash,
                $reader->nullableText('emailKeyId', 32),
                $reader->nullableText('name', 191),
                null,
                $propertyId,
                $when === false ? null : $when
            )
        );
    }

    public function getDedupeKey(Event $event): string
    {
        $event = $this->expect($event);
        return $event->getBindingType() . ':' . $event->getBindingId();
    }

    private function expect(Event $event): EarlierSaleCustomerIdentified
    {
        if (!$event instanceof EarlierSaleCustomerIdentified) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . EarlierSaleCustomerIdentified::class . ' only.'));
        }
        return $event;
    }
}
