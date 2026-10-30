<?php

namespace Siren\Commerce\Events;

use DateTimeInterface;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Commerce\Models\StoreProduct;

/**
 * One page of a store's products, as an import or a resync read them.
 *
 * Each product on the page is recorded as {@see ProductUpdated} records it.
 * The last page says when the import started, so the listener marks the
 * integration's listings at that store that the import didn't see as
 * removed.
 */
final class ProductsImported implements Event
{
    /**
     * @param int $propertyId The Property whose store it is, as for {@see ProductCreated}.
     * @param string $integration The integration the page came from.
     * @param list<StoreProduct> $products The page.
     * @param DateTimeInterface|null $completedImportStartedAt Set only on the last page: when the import began.
     */
    public function __construct(
        protected readonly int $propertyId,
        protected readonly string $integration,
        protected readonly array $products,
        protected readonly ?DateTimeInterface $completedImportStartedAt = null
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

    /**
     * @return list<StoreProduct>
     */
    public function getProducts(): array
    {
        return $this->products;
    }

    /**
     * Whether this is the import's last page.
     */
    public function isLastPage(): bool
    {
        return $this->completedImportStartedAt !== null;
    }

    public function getCompletedImportStartedAt(): ?DateTimeInterface
    {
        return $this->completedImportStartedAt;
    }

    public static function getId(): string
    {
        return 'products_imported';
    }
}
