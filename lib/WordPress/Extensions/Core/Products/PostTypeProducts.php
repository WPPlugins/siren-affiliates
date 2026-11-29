<?php

namespace Siren\WordPress\Extensions\Core\Products;

use DateTimeImmutable;
use DateTimeZone;
use Siren\Commerce\Events\ProductCreated;
use Siren\Commerce\Events\ProductDeleted;
use Siren\Commerce\Events\ProductUpdated;
use Siren\Commerce\Models\StoreProduct;
use WP_Post;

/**
 * The products a plugin keeps as WordPress posts, such as Easy Digital
 * Downloads' downloads or LearnDash's courses: what a store reports about
 * each, the product events its post hooks raise, and its pages for an
 * import.
 *
 * Each integration builds one with its own id and post types, and binds
 * {@see self::bindings()} in its own event bindings. A post in the trash is
 * a product the store no longer offers. Deleting it for good raises
 * {@see ProductDeleted}. A WordPress edition records the events at once, and
 * a connected site forwards them to Siren Cloud.
 */
class PostTypeProducts
{
    /** The statuses an import reads. Auto-drafts and revisions are no product yet. */
    public const STATUSES = ['publish', 'draft', 'pending', 'private', 'future', 'trash'];

    /**
     * @param string $integration The integration's own id, such as `edd`.
     * @param list<string> $postTypes The post types that are its products.
     * @param (callable(WP_Post): string)|null $sku Reads a product's SKU when it has exactly one.
     */
    public function __construct(
        protected string $integration,
        protected array $postTypes,
        protected $sku = null
    ) {
    }

    public function getIntegration(): string
    {
        return $this->integration;
    }

    /**
     * The event bindings for the integration's {@see \PHPNomad\Events\Interfaces\HasEventBindings::getEventBindings()}:
     * each post type's save, the trash and its restore, and deletion for good.
     *
     * @return array<class-string, list<array{action: string, transformer: callable}>>
     */
    public function bindings(): array
    {
        $saves = [];
        foreach ($this->postTypes as $postType) {
            $saves[] = ['action' => 'save_post_' . $postType, 'transformer' => fn($postId, $post = null, $update = true) => $this->saved($postId, $update)];
        }

        return [
            // A first save raises ProductCreated, a later one ProductUpdated.
            ProductUpdated::class => [
                ...$saves,
                ['action' => 'trashed_post', 'transformer' => fn($postId) => $this->changed($postId)],
                ['action' => 'untrashed_post', 'transformer' => fn($postId) => $this->changed($postId)],
            ],
            ProductDeleted::class => [
                ['action' => 'before_delete_post', 'transformer' => fn($postId) => $this->deleted($postId)],
            ],
        ];
    }

    /**
     * A product post was saved.
     *
     * @param mixed $postId
     * @param mixed $update False on the post's first save.
     */
    public function saved($postId, $update = true): ProductCreated|ProductUpdated|null
    {
        $product = $this->storeProductOf($postId);

        if ($product === null) {
            return null;
        }

        return $update ? new ProductUpdated(0, $product) : new ProductCreated(0, $product);
    }

    /**
     * A post went to the trash or came back.
     *
     * @param mixed $postId
     */
    public function changed($postId): ?ProductUpdated
    {
        $product = $this->storeProductOf($postId);

        return $product === null ? null : new ProductUpdated(0, $product);
    }

    /**
     * A post is about to be deleted for good.
     *
     * @param mixed $postId
     */
    public function deleted($postId): ?ProductDeleted
    {
        $post = $this->postOf($postId);

        return $post === null ? null : new ProductDeleted(0, $this->integration, (string) $post->ID, new DateTimeImmutable());
    }

    /**
     * One product as the store has it now, or null when the post is not one
     * of this integration's products.
     *
     * @param mixed $postId
     */
    public function storeProductOf($postId): ?StoreProduct
    {
        $post = $this->postOf($postId);

        return $post === null ? null : $this->describe($post);
    }

    /**
     * How many products {@see self::page()} lists in all.
     *
     * The same get_posts() query as a page, so other plugins' query filters
     * stay out of the count as they stay out of the pages. It reads only the
     * ids.
     */
    public function count(): int
    {
        $ids = get_posts([
            'post_type' => $this->postTypes,
            'post_status' => self::STATUSES,
            'numberposts' => -1,
            'fields' => 'ids',
        ]);

        return count($ids);
    }

    /**
     * One page of the store's products, oldest first, trashed ones included.
     *
     * @return list<StoreProduct>
     */
    public function page(int $offset, int $limit): array
    {
        $posts = get_posts([
            'post_type' => $this->postTypes,
            'post_status' => self::STATUSES,
            'numberposts' => max(1, $limit),
            'offset' => max(0, $offset),
            'orderby' => 'ID',
            'order' => 'ASC',
            // get_posts() leaves other plugins' query filters out by default.
        ]);

        return array_values(array_map(fn(WP_Post $post): StoreProduct => $this->describe($post), $posts));
    }

    protected function describe(WP_Post $post): StoreProduct
    {
        return new StoreProduct(
            $this->integration,
            (string) $post->ID,
            (string) $post->post_title,
            $this->sku === null ? '' : (string) ($this->sku)($post),
            $post->post_status !== 'trash',
            self::modifiedAt($post)
        );
    }

    /**
     * The post, when it is one of this integration's products: not a
     * revision, an autosave or the auto-draft WordPress makes when "Add New"
     * opens.
     *
     * @param mixed $postId
     */
    protected function postOf($postId): ?WP_Post
    {
        if (!is_numeric($postId) || (int) $postId <= 0) {
            return null;
        }

        $post = get_post((int) $postId);

        if (!$post instanceof WP_Post || !in_array($post->post_type, $this->postTypes, true) || $post->post_status === 'auto-draft') {
            return null;
        }

        if ((function_exists('wp_is_post_revision') && wp_is_post_revision($post->ID)) || (function_exists('wp_is_post_autosave') && wp_is_post_autosave($post->ID))) {
            return null;
        }

        return $post;
    }

    /**
     * When the post last changed, by WordPress's own record of it in UTC.
     */
    public static function modifiedAt(WP_Post $post): ?DateTimeImmutable
    {
        $modified = $post->post_modified_gmt;

        if ($modified === '' || str_starts_with($modified, '0000-00-00')) {
            return null;
        }

        $time = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $modified, new DateTimeZone('UTC'));

        return $time === false ? null : $time;
    }
}
