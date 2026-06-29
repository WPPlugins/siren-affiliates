<?php

namespace Siren\WordPress\Terms\Interfaces;

use WP_Term;

/**
 * Provides terms (taxonomies) attached to a post in a normalized shape.
 *
 * The native WordPress function `get_the_terms()` is polymorphic: it returns
 * `WP_Term[]` when terms exist, `false` when there are none, and `WP_Error`
 * on rare configuration faults. Letting that polymorphism leak into callers
 * has produced runtime crashes — most recently the Webdados WooCommerce
 * subscription path, where `Arr::pluck()` received `false` and threw a
 * TypeError mid-request, killing the post-payment chain.
 *
 * Implementations absorb the polymorphism so callers can rely on always
 * receiving an array. `false` and `WP_Error` returns from the underlying
 * WordPress API are normalized to empty arrays.
 */
interface TermProvider
{
    /**
     * Returns the terms attached to a post for the given taxonomy.
     *
     * @param int    $postId   Post identifier whose terms should be retrieved.
     * @param string $taxonomy Taxonomy slug (e.g. `product_cat`, `download_category`).
     *
     * @return WP_Term[] Terms associated with the post, or an empty array when
     *                   none exist or the underlying lookup signals an error.
     */
    public function getTerms(int $postId, string $taxonomy): array;

    /**
     * Returns the slugs of the terms attached to a post for the given taxonomy.
     *
     * @param int    $postId   Post identifier whose term slugs should be retrieved.
     * @param string $taxonomy Taxonomy slug (e.g. `product_cat`, `download_category`).
     *
     * @return string[] Term slugs associated with the post, or an empty array
     *                  when none exist or the underlying lookup signals an error.
     */
    public function getSlugs(int $postId, string $taxonomy): array;
}
