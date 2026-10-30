<?php

namespace Siren\EventForwarding\Core\Codecs;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Events\ProductsImported;
use Siren\EventForwarding\Core\Enums\ForwardedEventSlug;
use Siren\EventForwarding\Core\Interfaces\EventCodec;
use Siren\EventForwarding\Core\Services\WirePayloadReader;

/**
 * Wire format of {@see ProductsImported}, sent to `products-imported`.
 *
 *     { "integration": "wc", "products": [ { "platformId": "77", "name": "Hoodie", "offered": true } ], "completedImportStartedAt": "2026-10-21T10:00:00+00:00" }
 *
 * Each product has the fields of {@see WithStoreProductFields}. A page holds
 * up to {@see self::MAX_PRODUCTS}. Only the import's last page carries
 * `completedImportStartedAt`, and Siren Cloud then marks the integration's
 * listings at the sender's Property that the import didn't see as removed.
 * The pages of one integration leave the outbox in order, so the last page
 * is recorded last.
 */
class ProductsImportedCodec implements EventCodec
{
    use WithStoreProductFields;

    /** The most products one page carries. The import job sends 100. */
    public const MAX_PRODUCTS = 500;

    public static function getSlug(): string
    {
        return ForwardedEventSlug::PRODUCTS_IMPORTED;
    }

    public static function getEventClass(): string
    {
        return ProductsImported::class;
    }

    public function encode(Event $event): array
    {
        $event = $this->expect($event);
        $data = [
            'integration' => $event->getIntegration(),
            'products' => array_map(fn($product) => $this->productFields($product), $event->getProducts()),
        ];

        if ($event->getCompletedImportStartedAt() !== null) {
            $data['completedImportStartedAt'] = $event->getCompletedImportStartedAt()->format(DateTimeInterface::ATOM);
        }

        return $data;
    }

    public function decode(array $data, int $version, ?int $propertyId = null): Event
    {
        $reader = new WirePayloadReader($data);
        $reader->refuseUnknown(['integration', 'products', 'completedImportStartedAt']);
        $integration = $this->readIntegration($reader);
        $products = [];

        foreach ($reader->listOfObjects('products', self::MAX_PRODUCTS) as $product) {
            $product->refuseUnknown(['platformId', 'name', 'sku', 'offered', 'changedAt']);
            $products[] = $this->readProduct($product, $integration);
        }

        return new ProductsImported($propertyId ?? 0, $integration, $products, $this->readTime($reader, 'completedImportStartedAt'));
    }

    public function getDedupeKey(Event $event): ?string
    {
        return null;
    }

    /**
     * @throws \InvalidArgumentException When given another kind of event.
     */
    protected function expect(Event $event): ProductsImported
    {
        if (!$event instanceof ProductsImported) {
            throw new \InvalidArgumentException(\esc_html(static::class . ' handles ' . ProductsImported::class . ' only.'));
        }

        return $event;
    }
}
