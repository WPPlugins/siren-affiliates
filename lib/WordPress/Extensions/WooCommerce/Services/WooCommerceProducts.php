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
 * Products and variations each use their own id. Variations name their parent
 * so the product index can group them and inherit owners. WooCommerce hooks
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
        $this->posts = new PostTypeProducts(self::INTEGRATION, ['product', 'product_variation']);
    }

    /**
     * @return array<class-string, list<array{action: string, transformer: callable}>>
     */
    public function bindings(): array
    {
        return [
            ProductCreated::class => [
                ['action' => 'woocommerce_new_product', 'transformer' => fn($productId) => $this->created($productId)],
                ['action' => 'woocommerce_new_product_variation', 'transformer' => fn($productId) => $this->created($productId)],
            ],
            ProductUpdated::class => [
                ['action' => 'woocommerce_update_product', 'transformer' => fn($productId) => $this->updated($productId)],
                ['action' => 'woocommerce_update_product_variation', 'transformer' => fn($productId) => $this->updated($productId)],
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
     * One product or variation as the store has it now.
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
     * Every product type, including variations.
     *
     * @return list<string>
     */
    protected function types(): array
    {
        return array_values(array_unique([...array_map('strval', array_keys(wc_get_product_types())), 'variation']));
    }

    protected function describe(WC_Product $product): ?StoreProduct
    {
        if ($product->get_status() === 'auto-draft') {
            return null;
        }

        $modified = $product->get_date_modified();

        return new StoreProduct(
            self::INTEGRATION,
            (string) $product->get_id(),
            (string) $product->get_name(),
            WooCommerceVariations::skuOf($product),
            StoreProduct::offeredAtStatus(self::INTEGRATION, $product->get_status()),
            $modified instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($modified) : null,
            WooCommerceVariations::parentIdOf($product)
        );
    }
}
