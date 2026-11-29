<?php

namespace Siren\Recipes\Service\Providers;

use Siren\Vendor\PHPNomad\Cache\Exceptions\CachedItemNotFoundException;
use Siren\Vendor\PHPNomad\Cache\Interfaces\CacheStrategy;
use Siren\Vendor\PHPNomad\Fetch\Interfaces\FetchStrategy;
use Siren\Vendor\PHPNomad\Fetch\Models\FetchPayload;
use Siren\Recipes\Core\Exceptions\RecipeFetchException;
use Siren\Recipes\Core\Interfaces\RecipeSourceConfigProvider;
use Siren\Recipes\Core\Traits\CanDescribeFetchFailure;

/**
 * Reads the published recipe catalog from Beacon's public catalog endpoint.
 *
 * This is the browse-side companion to {@see BeaconRecipeSourceStrategy} (which
 * fetches a single recipe by id). Beacon exposes the catalog unauthenticated —
 * it is published marketing content, and each entry already carries the recipe
 * payload — so a Siren install can browse, filter, and then apply a recipe
 * directly without a Beacon token or a third-party handoff.
 *
 * The catalog is published marketing content that changes rarely, so each
 * non-empty response is cached for an hour. Empty responses are not cached, so
 * a catalog that is still being published can be read on the next request. The
 * cache is keyed by the filter set, so the
 * common case — the browser fetching the full catalog with no filters — shares a
 * single entry across every install on this server, keeping Beacon traffic to one
 * request an hour rather than one per page view. Caching goes through
 * {@see CacheStrategy} directly (not {@see \PHPNomad\Cache\Services\CacheableService})
 * so it is not subject to the cache policy that disables query caching under
 * WP_DEBUG; see {@see BeaconRecipeCatalogStrategyTest}.
 *
 * @see \Siren\Recipes\Core\Interfaces\RecipeSourceConfigProvider
 */
class BeaconRecipeCatalogStrategy
{
    use CanDescribeFetchFailure;

    /** Filters Beacon understands; plural facets are comma-joined. */
    private const FILTER_KEYS = ['type', 'goal', 'requiredFeatures', 'integrations', 'tier', 'q', 'limit'];

    /** How long a catalog response stays cached. One hour balances freshness
     * against load: recipes change rarely, but an hour bounds how long a newly
     * published recipe takes to appear. */
    private const CACHE_TTL_SECONDS = 3600;

    public function __construct(
        protected FetchStrategy $fetchStrategy,
        protected RecipeSourceConfigProvider $configProvider,
        protected CacheStrategy $cache
    ) {
    }

    /**
     * Fetch catalog recipes from Beacon, optionally filtered server-side.
     *
     * @param array<string, mixed> $filters Any of type/goal/requiredFeatures/
     *        integrations/tier/q/limit. Array values are comma-joined.
     * @return array<int, array<string, mixed>> The catalog recipe records.
     * @throws RecipeFetchException On connection failure or a non-2xx response.
     */
    public function fetchCatalog(array $filters = []): array
    {
        $cacheKey = $this->cacheKey($filters);

        if ($this->cache->exists($cacheKey)) {
            try {
                return $this->cache->get($cacheKey);
            } catch (CachedItemNotFoundException $e) {
                // Evicted between the exists() check and get(); fall through and re-fetch.
            }
        }

        // The base URL is resolved inside the try: a missing BEACON_URL throws,
        // and that has to surface as a fetch failure the controller can answer,
        // not as an uncaught error.
        try {
            $url = $this->configProvider->getBeaconBaseUrl() . '/recipes/catalog';

            $query = $this->buildQuery($filters);
            if ($query !== '') {
                $url .= '?' . $query;
            }

            $response = $this->fetchStrategy->fetch(
                new FetchPayload($url, null, 'GET', ['Accept' => 'application/json'])
            );
        } catch (\Exception $e) {
            throw new RecipeFetchException(
                \esc_html('Failed to connect to Beacon recipe catalog: ' . $e->getMessage()),
                0,
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- chaining only.
                $e /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            );
        }

        $status = $response->getStatus();
        if ($status < 200 || $status >= 300) {
            $reason = $this->describeFetchFailure($response);

            throw new RecipeFetchException(
                \esc_html($reason !== null
                    ? "Beacon recipe catalog request failed: {$reason}"
                    : "Beacon returned HTTP {$status} for the recipe catalog."
            ));
        }

        try {
            $data = $response->getJson();
        } catch (\Exception $e) {
            throw new RecipeFetchException(
                'Beacon returned invalid JSON for the recipe catalog.',
                0,
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- chaining only.
                $e /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            );
        }

        $recipes = $data['recipes'] ?? null;
        $recipes = is_array($recipes) ? $recipes : [];

        if ($recipes !== []) {
            $this->cache->set($cacheKey, $recipes, self::CACHE_TTL_SECONDS);
        }

        return $recipes;
    }

    /**
     * Build a stable cache key for a filter set. Filters are sorted so requests
     * that differ only in param order share an entry; the no-filter case (the
     * browser fetching the full catalog) collapses to a single shared key.
     *
     * @param array<string, mixed> $filters
     */
    private function cacheKey(array $filters): string
    {
        ksort($filters);

        return 'recipe_catalog_' . md5(serialize($filters));
    }

    /**
     * Build a URL query string from the supported filter keys. Array values are
     * comma-joined; empty values are dropped.
     *
     * @param array<string, mixed> $filters
     */
    private function buildQuery(array $filters): string
    {
        $params = [];
        foreach (self::FILTER_KEYS as $key) {
            if (!array_key_exists($key, $filters)) {
                continue;
            }

            $value = $filters[$key];
            if (is_array($value)) {
                $value = implode(',', array_filter(array_map('strval', $value), static fn($v) => $v !== ''));
            }

            $value = (string) $value;
            if ($value !== '') {
                $params[$key] = $value;
            }
        }

        return http_build_query($params);
    }
}
