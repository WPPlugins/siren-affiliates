<?php

namespace Siren\WordPress\Terms\Strategies;

use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\WordPress\Terms\Interfaces\TermProvider;
use WP_Term;

/**
 * WordPress implementation of {@see TermProvider} backed by `get_the_terms()`.
 *
 * Absorbs the polymorphic return of `get_the_terms()` — `WP_Term[]`, `false`,
 * or `WP_Error` — into a single contract: always an `array`. Callers depend
 * on the interface and never need to think about `false`/`WP_Error` again.
 */
final class WordPressTermProvider implements TermProvider
{
    /**
     * @inheritDoc
     */
    public function getTerms(int $postId, string $taxonomy): array
    {
        $terms = get_the_terms($postId, $taxonomy);

        return is_array($terms) ? $terms : [];
    }

    /**
     * @inheritDoc
     */
    public function getSlugs(int $postId, string $taxonomy): array
    {
        return Arr::pluck($this->getTerms($postId, $taxonomy), 'slug');
    }
}
