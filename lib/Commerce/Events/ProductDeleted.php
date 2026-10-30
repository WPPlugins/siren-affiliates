<?php

namespace Siren\Commerce\Events;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A store deleted one of its products for good.
 *
 * Siren marks that store's listing removed. It never deletes its own
 * product, because the product may sell on another store, a renewal can
 * still name the removed listing, and the owners stay with the product.
 */
final class ProductDeleted implements Event
{
    /**
     * @param int $propertyId The Property whose store it is, as for {@see ProductCreated}.
     * @param string $integration The integration's own id, such as `wc`.
     * @param string $platformId The store's id for the product.
     * @param DateTimeInterface|null $changedAt When the store deleted it, or null for now.
     */
    public function __construct(
        protected readonly int $propertyId,
        protected readonly string $integration,
        protected readonly string $platformId,
        protected readonly ?DateTimeInterface $changedAt = null
    ) {
    }

    public function getPropertyId(): int
    {
        return $this->propertyId;
    }

    public function getIntegration(): string
    {
        return $this->integration;
    }

    public function getPlatformId(): string
    {
        return $this->platformId;
    }

    public function getChangedAt(): ?DateTimeInterface
    {
        return $this->changedAt;
    }

    public static function getId(): string
    {
        return 'product_deleted';
    }
}
