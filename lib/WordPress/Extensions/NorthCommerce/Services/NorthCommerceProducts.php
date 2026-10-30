<?php

namespace Siren\WordPress\Extensions\NorthCommerce\Services;

use DateTimeImmutable;
use Siren\Commerce\Events\ProductCreated;
use Siren\Commerce\Events\ProductDeleted;
use Siren\Commerce\Events\ProductUpdated;
use Siren\Commerce\Models\StoreProduct;

/**
 * The store's North Commerce products, as Siren records them.
 *
 * North Commerce keeps products in its own tables and announces each create,
 * update and delete. Moving a product to its trash announces nothing, so the
 * next import marks a trashed product removed.
 */
class NorthCommerceProducts
{
    public const INTEGRATION = 'nc';

    public function __construct(protected NorthCommerceRecords $records)
    {
    }

    /**
     * The event bindings for the integration's own. The products are read
     * only when a hook fires, so binding needs nothing from the container.
     *
     * @param callable(): self $products
     * @return array<class-string, list<array{action: string, transformer: callable}>>
     */
    public static function bindingsFor(callable $products): array
    {
        return [
            ProductCreated::class => [
                ['action' => 'north-commerce/product/created', 'transformer' => fn($productId) => $products()->created($productId)],
            ],
            ProductUpdated::class => [
                ['action' => 'north-commerce/product/update/success', 'transformer' => fn($productId) => $products()->updated($productId)],
            ],
            ProductDeleted::class => [
                ['action' => 'north-commerce/product/deleted', 'transformer' => fn($productId) => $products()->deleted($productId)],
            ],
        ];
    }

    /**
     * @param mixed $productId
     */
    public function created($productId): ?ProductCreated
    {
        $product = $this->storeProductOf($productId);

        return $product === null ? null : new ProductCreated(0, $product);
    }

    /**
     * @param mixed $productId
     */
    public function updated($productId): ?ProductUpdated
    {
        $product = $this->storeProductOf($productId);

        return $product === null ? null : new ProductUpdated(0, $product);
    }

    /**
     * @param mixed $productId
     */
    public function deleted($productId): ?ProductDeleted
    {
        return is_numeric($productId) && (int) $productId > 0
            ? new ProductDeleted(0, self::INTEGRATION, (string) (int) $productId, new DateTimeImmutable())
            : null;
    }

    /**
     * @param mixed $productId
     */
    public function storeProductOf($productId): ?StoreProduct
    {
        if (!is_numeric($productId) || (int) $productId <= 0) {
            return null;
        }

        $row = $this->records->product((int) $productId);

        return $row === null ? null : $this->describe($row + ['id' => (int) $productId]);
    }

    public function count(): int
    {
        return $this->records->productCount();
    }

    /**
     * One page of the products the store lists. Trashed ones are left out,
     * so the import's last page marks them removed.
     *
     * @return list<StoreProduct>
     */
    public function page(int $offset, int $limit): array
    {
        return array_values(array_filter(array_map(fn(array $row): ?StoreProduct => $this->describe($row), $this->records->productPage($offset, $limit))));
    }

    /**
     * @param array<string, mixed> $row
     */
    protected function describe(array $row): ?StoreProduct
    {
        $id = is_numeric($row['id'] ?? null) ? (int) $row['id'] : 0;

        if ($id <= 0) {
            return null;
        }

        $status = is_array($row['product_status'] ?? null) ? ($row['product_status']['slug'] ?? null) : null;
        $sku = $row['sku'] ?? null;
        $updated = $row['updated_at'] ?? null;

        return new StoreProduct(
            self::INTEGRATION,
            (string) $id,
            (string) ($row['name'] ?? ''),
            is_string($sku) ? $sku : '',
            $status !== NorthCommerceRecords::TRASHED,
            is_string($updated) && $updated !== '' ? self::utc($updated) : null
        );
    }

    protected static function utc(string $time): ?DateTimeImmutable
    {
        try {
            return new DateTimeImmutable($time, new \DateTimeZone('UTC'));
        } catch (\Exception $e) {
            return null;
        }
    }
}
