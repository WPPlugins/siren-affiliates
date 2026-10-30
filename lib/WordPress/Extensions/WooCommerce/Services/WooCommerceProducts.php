<?php

namespace Siren\WordPress\Extensions\WooCommerce\Services;

use DateTimeImmutable;
use DateTimeInterface;
use Siren\Commerce\Events\ProductCreated;
use Siren\Commerce\Events\ProductDeleted;
use Siren\Commerce\Events\ProductUpdated;
use Siren\Commerce\Models\StoreProduct;
use Siren\WordPress\Extensions\Core\Products\PostTypeProducts;
use WC_Product;

/**
 * The store's WooCommerce products, as Siren records them.
 *
 * Owners and sales name a product by its own id, never a variation's, so a
 * variation is no product here. WooCommerce's own create and update hooks
 * carry every save, from the admin, the REST API or the command line, and
 * the trash, its restore and deletion for good are the `product` post's.
 */
class WooCommerceProducts
{
    public const INTEGRATION = 'wc';

    /** The statuses an import reads, trashed products included. */
    protected const STATUSES = ['publish', 'draft', 'pending', 'private', 'future', 'trash'];

    protected PostTypeProducts $posts;

    public function __construct()
    {
        $this->posts = new PostTypeProducts(self::INTEGRATION, ['product']);
    }

    /**
     * @return array<class-string, list<array{action: string, transformer: callable}>>
     */
    public function bindings(): array
    {
        return [
            ProductCreated::class => [
                ['action' => 'woocommerce_new_product', 'transformer' => fn($productId) => $this->created($productId)],
            ],
            ProductUpdated::class => [
                ['action' => 'woocommerce_update_product', 'transformer' => fn($productId) => $this->updated($productId)],
                ['action' => 'trashed_post', 'transformer' => fn($postId) => $this->updated($postId)],
                ['action' => 'untrashed_post', 'transformer' => fn($postId) => $this->updated($postId)],
            ],
            ProductDeleted::class => [
                ['action' => 'before_delete_post', 'transformer' => fn($postId) => $this->posts->deleted($postId)],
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
     * One product as the store has it now, or null for a variation or no
     * product at all.
     *
     * @param mixed $productId
     */
    public function storeProductOf($productId): ?StoreProduct
    {
        if (!is_numeric($productId) || (int) $productId <= 0 || !function_exists('wc_get_product')) {
            return null;
        }

        $product = wc_get_product((int) $productId);

        return $product instanceof WC_Product ? $this->describe($product) : null;
    }

    public function count(): int
    {
        $found = wc_get_products([
            'status' => self::STATUSES,
            'type' => $this->types(),
            'limit' => 1,
            'paginate' => true,
            'return' => 'ids',
        ]);

        return max(0, (int) $found->total);
    }

    /**
     * @return list<StoreProduct>
     */
    public function page(int $offset, int $limit): array
    {
        $products = wc_get_products([
            'status' => self::STATUSES,
            'type' => $this->types(),
            'limit' => max(1, $limit),
            'offset' => max(0, $offset),
            'orderby' => 'ID',
            'order' => 'ASC',
            'return' => 'objects',
        ]);

        return array_values(array_filter(array_map(fn($product): ?StoreProduct => $product instanceof WC_Product ? $this->describe($product) : null, $products)));
    }

    /**
     * The product types that are products, never variations.
     *
     * @return list<string>
     */
    protected function types(): array
    {
        return array_values(array_filter(array_map('strval', array_keys(wc_get_product_types())), fn(string $type) => $type !== 'variation'));
    }

    protected function describe(WC_Product $product): ?StoreProduct
    {
        if ($product->is_type('variation') || $product->get_status() === 'auto-draft') {
            return null;
        }

        $modified = $product->get_date_modified();

        return new StoreProduct(
            self::INTEGRATION,
            (string) $product->get_id(),
            (string) $product->get_name(),
            (string) $product->get_sku(),
            $product->get_status() !== 'trash',
            $modified instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($modified) : null
        );
    }
}
