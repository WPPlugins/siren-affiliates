<?php

namespace Siren\EventForwarding\Core\Codecs;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\ProductCreated;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Services\WirePayloadReader;

/**
 * Wire format of {@see ProductCreated}, sent to `product-created`.
 *
 *     { "integration": "wc", "platformId": "77", "name": "Hoodie", "sku": "HOOD-1", "offered": true, "changedAt": "2026-10-21T10:00:00+00:00" }
 *
 * See {@see WithStoreProductFields}. Siren Cloud records the product at the
 * sender's Property, whatever the sender says, and a repeat changes nothing,
 * so a repeat is recognised by the sender's event id only.
 */
class ProductCreatedCodec implements EventCodec
{
    use WithStoreProductFields;

    public static function getSlug(): string
    {
        return ForwardedEventSlug::PRODUCT_CREATED;
    }

    public static function getEventClass(): string
    {
        return ProductCreated::class;
    }

    public function encode(Event $event): array
    {
        $product = $this->expect($event)->getProduct();

        return ['integration' => $product->getIntegration(), ...$this->productFields($product)];
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['integration', 'platformId', 'name', 'sku', 'offered', 'changedAt']);

        return new ProductCreated($propertyId ?? 0, $this->readProduct($reader, $this->readIntegration($reader)));
    }

    public function getDedupeKey(Event $event): ?string
    {
        return null;
    }

    /**
     * @throws \InvalidArgumentException When given another kind of event.
     */
    protected function expect(Event $event): ProductCreated
    {
        if (!$event instanceof ProductCreated) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . ProductCreated::class . ' only.'));
        }

        return $event;
    }
}
