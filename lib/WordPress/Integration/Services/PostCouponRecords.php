<?php

namespace Siren\WordPress\Integration\Services;

use Siren\Commerce\Models\StoreCoupon;
use WP_Post;

/**
 * Reads a store's coupons kept as posts, such as WooCommerce's `shop_coupon`
 * and LifterLMS's `llms_coupon`: the post id is the store's id for the
 * coupon, the title is its code, and a trashed post is a deleted coupon.
 */
class PostCouponRecords
{
    /** The statuses a coupon post can hold, trash included. */
    protected const STATUSES = ['publish', 'future', 'draft', 'pending', 'private', 'trash'];

    /**
     * The coupon a post holds, or null when the post isn't a coupon of this
     * type or is still an unsaved draft.
     */
    public function fromPost(int $postId, string $postType): ?StoreCoupon
    {
        $post = get_post($postId);

        if (!$post instanceof WP_Post || $post->post_type !== $postType || $post->post_status === 'auto-draft') {
            return null;
        }

        return new StoreCoupon((string) $post->ID, trim((string) $post->post_title), '', $post->post_status === 'trash');
    }

    /**
     * One page of the coupons of a post type, oldest first.
     *
     * @param int<0, max> $offset
     * @param int<1, max> $limit
     * @return list<StoreCoupon>
     */
    public function page(string $postType, int $offset, int $limit): array
    {
        $posts = get_posts([
            'post_type' => $postType,
            'post_status' => self::STATUSES,
            'orderby' => 'ID',
            'order' => 'ASC',
            'posts_per_page' => $limit,
            'offset' => $offset,
            'no_found_rows' => true,
            // get_posts() leaves other plugins' query filters out by default.
        ]);

        return array_values(array_map(
            fn (WP_Post $post) => new StoreCoupon((string) $post->ID, trim((string) $post->post_title), '', $post->post_status === 'trash'),
            $posts
        ));
    }
}
