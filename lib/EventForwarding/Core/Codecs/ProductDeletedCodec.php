<?php

namespace Siren\EventForwarding\Core\Codecs;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\ProductDeleted;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Services\WirePayloadReader;
use Siren\StoreRecords\Core\Support\StoreIdentityFields;

/**
 * Wire format of {@see ProductDeleted}, sent to `product-deleted`.
 *
 *     { "integration": "wc", "platformId": "77", "changedAt": "2026-10-21T10:00:00+00:00" }
 *
 * `changedAt` is optional. Siren Cloud marks the listing at the sender's
 * Property removed and keeps its product and owners.
 */
class ProductDeletedCodec implements EventCodec
{
    use WithStoreProductFields;

    public static function getSlug(): string
    {
        return ForwardedEventSlug::PRODUCT_DELETED;
    }

    public static function getEventClass(): string
    {
        return ProductDeleted::class;
    }

    public function encode(Event $event): array
    {
        $event = $this->expect($event);
        $data = ['integration' => $event->getIntegration(), 'platformId' => $event->getPlatformId()];

        if ($event->getChangedAt() !== null) {
            $data['changedAt'] = $event->getChangedAt()->format(DateTimeInterface::ATOM);
        }

        return $data;
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['integration', 'platformId', 'changedAt']);

        return new ProductDeleted(
            $propertyId ?? 0,
            $this->readIntegration($reader),
            $reader->identifier('platformId', StoreIdentityFields::PLATFORM_ID_LENGTH),
            $this->readTime($reader, 'changedAt')
        );
    }

    public function getDedupeKey(Event $event): ?string
    {
        return null;
    }

    /**
     * @throws \InvalidArgumentException When given another kind of event.
     */
    protected function expect(Event $event): ProductDeleted
    {
        if (!$event instanceof ProductDeleted) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . ProductDeleted::class . ' only.'));
        }

        return $event;
    }
}
