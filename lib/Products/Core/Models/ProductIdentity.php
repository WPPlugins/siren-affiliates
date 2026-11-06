<?php

namespace Siren\Products\Core\Models;

use DateTime;
use Siren\Vendor\PHPNomad\Database\Traits\WithCreatedDate;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithSingleIntIdentity;
use Siren\StoreRecords\Core\Interfaces\StoreIdentity;
use Siren\StoreRecords\Core\Traits\WithStoreIdentity;

/**
 * One store's listing of a Siren product: the product at one Property, in
 * one integration, under the store's own id.
 *
 * It carries the columns every identity shares (see
 * {@see \Siren\StoreRecords\Core\Support\StoreIdentityFields}), and the
 * product's own:
 *
 * - The name this store last reported, so Siren can tell a store rename from
 *   an ordinary save, and its normalized key, so a name match is an indexed
 *   lookup ({@see \Siren\Products\Core\Support\ProductNameKey}).
 * - The store's SKU, when the product has exactly one. Suggestions read it.
 *   Attribution never does.
 * - When Siren last saw the listing, by Siren's own clock. A full import
 *   marks the listings it didn't see as deleted by this time.
 */
final class ProductIdentity implements StoreIdentity
{
    use WithSingleIntIdentity;
    use WithCreatedDate;
    use WithStoreIdentity;

    /** The columns a product identity is matched by. */
    public const MATCH_COLUMNS = ['sku', 'nameKey'];

    /** The longest SKU Siren keeps. Longer SKUs are left out. */
    public const SKU_LENGTH = 191;

    /**
     * @param int $productId The Siren product.
     * @param string $name The name this store last reported.
     * @param string $nameKey The name, normalized for matching.
     * @param string $sku The store's SKU when the product has exactly one, or empty.
     * @param int $propertyId The Property, or 0 on a standalone install or for every Property.
     * @param string $integration The integration's own id, such as `wc` or `shopify`.
     * @param string|null $platformId The store's id for its product, or null until Siren learns it.
     * @param bool $deleted Whether the store deleted, trashed or archived its product.
     * @param DateTime|null $lastSeenAt When a save, import, webhook or sale last confirmed the listing, by Siren's clock.
     * @param DateTime|null $modifiedDate When the store last changed its product, as its event reported it.
     */
    public function __construct(
        int $id,
        protected int $productId,
        protected string $name,
        protected string $nameKey,
        protected string $sku,
        int $propertyId,
        string $integration,
        ?string $platformId,
        bool $deleted,
        protected ?DateTime $lastSeenAt = null,
        ?DateTime $createdDate = null,
        ?DateTime $modifiedDate = null,
        protected ?string $parentPlatformId = null
    ) {
        $this->id = $id;
        $this->propertyId = $propertyId;
        $this->integration = $integration;
        $this->platformId = $platformId;
        $this->deleted = $deleted;
        $this->createdDate = $createdDate ?? new DateTime();
        $this->modifiedDate = $modifiedDate ?? clone $this->createdDate;
    }

    public function getProductId(): int
    {
        return $this->productId;
    }

    public function getRecordId(): int
    {
        return $this->productId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getNameKey(): string
    {
        return $this->nameKey;
    }

    public function getSku(): string
    {
        return $this->sku;
    }

    public function getLastSeenAt(): ?DateTime
    {
        return $this->lastSeenAt;
    }

    public function getParentPlatformId(): ?string
    {
        return $this->parentPlatformId;
    }

    /** @inheritDoc */
    public function getMatchValues(): array
    {
        return array_filter(
            ['sku' => $this->sku, 'nameKey' => $this->nameKey],
            fn (string $value) => $value !== ''
        );
    }
}
