<?php

namespace Siren\Commerce\Models;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * One product as a store reports it: which integration, the store's own id,
 * the name and SKU, whether the store still offers it, and when the store
 * last changed it.
 *
 * It holds only what Siren needs to index the product. Prices and stock stay
 * in the store.
 */
final class StoreProduct
{
    /**
     * @param string $integration The integration's own id, such as `wc`, `edd` or `shopify`.
     * @param string $platformId The store's id for the product, such as `77`, `3__5` or `prod_…`.
     * @param string $name The store's name for it.
     * @param string $sku The store's SKU when the product has exactly one, or empty.
     * @param bool $offered Whether the store still offers it. False when it's trashed, archived or inactive.
     * @param DateTimeInterface|null $changedAt When the store last changed it, or null when the store doesn't say.
     */
    public function __construct(
        protected string $integration,
        protected string $platformId,
        protected string $name,
        protected string $sku = '',
        protected bool $offered = true,
        protected ?DateTimeInterface $changedAt = null,
        protected ?string $parentPlatformId = null
    ) {
    }

    /**
     * Whether a WordPress store's status for a product means the store offers
     * it. A trashed product is not offered. WooCommerce keeps a variation with
     * Enabled unticked, and a product only its admins can buy, as `private`.
     * Those stay listed, since their past sales link to them, but they are not
     * sold now. Other integrations use `private` for things they do sell, such
     * as a membership reached by its own link.
     *
     * A Medusa store offers a product only once it is `published`. Medusa
     * keeps a product being made as `draft`, one waiting for approval as
     * `proposed` and a refused one as `rejected`. A product sent with no
     * status counts as offered, as on every platform.
     */
    public static function offeredAtStatus(string $integration, ?string $status): bool
    {
        if ($integration === 'medusa') {
            return $status === null || $status === 'published';
        }

        return $status !== 'trash' && !($integration === 'wc' && $status === 'private');
    }

    public function getIntegration(): string
    {
        return $this->integration;
    }

    public function getPlatformId(): string
    {
        return $this->platformId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getSku(): string
    {
        return $this->sku;
    }

    public function isOffered(): bool
    {
        return $this->offered;
    }

    public function getChangedAt(): ?DateTimeInterface
    {
        return $this->changedAt;
    }

    public function getParentPlatformId(): ?string
    {
        return $this->parentPlatformId;
    }

    /**
     * The fields as plain values, for forwarding and logs.
     *
     * @return array{integration: string, platformId: string, name: string, sku: string, offered: bool, changedAt: string|null}
     */
    public function toArray(): array
    {
        $fields = [
            'integration' => $this->integration,
            'platformId' => $this->platformId,
            'name' => $this->name,
            'sku' => $this->sku,
            'offered' => $this->offered,
            'changedAt' => $this->changedAt?->format(DateTimeInterface::ATOM),
        ];

        if ($this->parentPlatformId !== null) {
            $fields['parentPlatformId'] = $this->parentPlatformId;
        }

        return $fields;
    }

    /**
     * @param array<string, mixed> $fields
     */
    public static function fromArray(array $fields): self
    {
        $changedAt = $fields['changedAt'] ?? null;

        return new self(
            (string) ($fields['integration'] ?? ''),
            (string) ($fields['platformId'] ?? ''),
            (string) ($fields['name'] ?? ''),
            (string) ($fields['sku'] ?? ''),
            (bool) ($fields['offered'] ?? true),
            is_string($changedAt) && $changedAt !== '' ? new DateTimeImmutable($changedAt) : null,
            isset($fields['parentPlatformId']) && $fields['parentPlatformId'] !== '' ? (string) $fields['parentPlatformId'] : null
        );
    }
}
