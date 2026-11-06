<?php

namespace Siren\EventForwarding\Core\Codecs;

use DateTimeImmutable;
use DateTimeInterface;
use Siren\Commerce\Models\StoreProduct;
use Siren\EventForwarding\Core\Exceptions\InvalidEventPayloadException;
use Siren\EventForwarding\Core\Services\WirePayloadReader;
use Siren\StoreRecords\Core\Support\StoreIdentityFields;

/**
 * The fields a store product travels with, shared by the product events'
 * wire formats:
 *
 *     { "platformId": "77", "name": "Hoodie", "sku": "HOOD-1", "offered": true, "changedAt": "2026-10-21T10:00:00+00:00", "parentPlatformId": "70" }
 *
 * `sku`, `changedAt` and `parentPlatformId` are optional. `parentPlatformId`
 * names a variation's parent product. The integration travels beside them.
 * A product event names no shopper, so it never carries a tracking token.
 */
trait WithStoreProductFields
{
    /** The longest product name accepted. Siren keeps the first 255 characters. */
    public const NAME_MAX_LENGTH = 1000;

    /** The longest SKU accepted. Siren keeps one only when it fits its column. */
    public const SKU_MAX_LENGTH = 255;

    /** The fields of a product, as each product event's own fields list them. */
    public const PRODUCT_FIELDS = ['platformId', 'name', 'sku', 'offered', 'changedAt', 'parentPlatformId'];

    /**
     * @return array<string, mixed>
     */
    protected function productFields(StoreProduct $product): array
    {
        $fields = [
            'platformId' => $product->getPlatformId(),
            'name' => $product->getName(),
            'offered' => $product->isOffered(),
        ];

        if ($product->getSku() !== '') {
            $fields['sku'] = $product->getSku();
        }

        if ($product->getChangedAt() !== null) {
            $fields['changedAt'] = $product->getChangedAt()->format(DateTimeInterface::ATOM);
        }

        if ($product->getParentPlatformId() !== null) {
            $fields['parentPlatformId'] = $product->getParentPlatformId();
        }

        return $fields;
    }

    /**
     * @throws InvalidEventPayloadException
     */
    protected function readProduct(WirePayloadReader $reader, string $integration): StoreProduct
    {
        $offered = $reader->has('offered') ? $reader->raw('offered') : true;

        if (!is_bool($offered)) {
            throw $reader->failure('offered', 'must be true or false');
        }

        return new StoreProduct(
            $integration,
            $reader->identifier('platformId', StoreIdentityFields::PLATFORM_ID_LENGTH),
            $reader->text('name', self::NAME_MAX_LENGTH, 0),
            (string) $reader->nullableText('sku', self::SKU_MAX_LENGTH, 0),
            $offered,
            $this->readTime($reader, 'changedAt'),
            $reader->has('parentPlatformId') ? $reader->nullableIdentifier('parentPlatformId', StoreIdentityFields::PLATFORM_ID_LENGTH) : null
        );
    }

    /**
     * @throws InvalidEventPayloadException
     */
    protected function readIntegration(WirePayloadReader $reader): string
    {
        $integration = $reader->text('integration', StoreIdentityFields::INTEGRATION_LENGTH);

        if (preg_match('/^[a-z0-9_-]+$/', $integration) !== 1) {
            throw $reader->failure('integration', 'must name an integration in lower-case letters, digits, underscores and hyphens');
        }

        return $integration;
    }

    /**
     * @throws InvalidEventPayloadException
     */
    protected function readTime(WirePayloadReader $reader, string $field): ?DateTimeImmutable
    {
        $text = $reader->nullableText($field, 64);

        if ($text === null) {
            return null;
        }

        $time = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $text);

        if ($time === false) {
            throw $reader->failure($field, 'must be a time such as 2026-10-21T10:00:00+00:00');
        }

        return $time;
    }
}
