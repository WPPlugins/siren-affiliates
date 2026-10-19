<?php

namespace Siren\Integrations\Service\Providers;

use Siren\Vendor\PHPNomad\Cache\Exceptions\CachedItemNotFoundException;
use Siren\Vendor\PHPNomad\Cache\Interfaces\CacheStrategy;
use Siren\Vendor\PHPNomad\Fetch\Interfaces\FetchStrategy;
use Siren\Vendor\PHPNomad\Fetch\Models\FetchPayload;
use Siren\Integrations\Core\Exceptions\IntegrationCatalogFetchException;
use Siren\Recipes\Core\Interfaces\RecipeSourceConfigProvider;
use Siren\Recipes\Core\Traits\CanDescribeFetchFailure;

/**
 * Reads Beacon's public integration connector catalog.
 *
 * The connector-directory companion to {@see \Siren\Recipes\Service\Providers\BeaconRecipeCatalogStrategy}:
 * where that fetches installable programs, this fetches the sources they connect
 * to. Beacon publishes both catalogs unauthenticated (marketing content), so a
 * Siren install can browse without a Beacon token, then annotate each connector
 * with the org's live connect-state.
 *
 * The catalog changes rarely, so each response is cached for an hour keyed by the
 * filter set — the common no-filter fetch collapses to one shared entry across
 * every install on this server. Caching goes through {@see CacheStrategy}
 * directly (not CacheableService) to match the recipe catalog's caching posture.
 *
 * The Beacon base URL is shared with the recipe catalog, so this reuses
 * {@see RecipeSourceConfigProvider} rather than declaring a parallel one.
 */
class BeaconIntegrationCatalogStrategy
{
    use CanDescribeFetchFailure;

    /** Filters Beacon understands; plural facets are comma-joined. */
    private const FILTER_KEYS = ['category', 'posture', 'setup', 'edition', 'tier', 'capability', 'feature', 'q', 'limit'];

    /** One hour balances freshness against load; the connector set is stable. */
    private const CACHE_TTL_SECONDS = 3600;

    public function __construct(
        protected FetchStrategy $fetchStrategy,
        protected RecipeSourceConfigProvider $configProvider,
        protected CacheStrategy $cache
    ) {
    }

    /**
     * Fetch the integration catalog from Beacon, optionally filtered server-side.
     *
     * @param array<string, mixed> $filters Any of the supported filter keys.
     * @return array{facets: array<string, mixed>, integrations: array<int, array<string, mixed>>}
     * @throws IntegrationCatalogFetchException On connection failure or a non-2xx response.
     */
    public function fetchCatalog(array $filters = []): array
    {
        $cacheKey = $this->cacheKey($filters);

        if ($this->cache->exists($cacheKey)) {
            try {
                return $this->cache->get($cacheKey);
            } catch (CachedItemNotFoundException $e) {
                // Evicted between exists() and get(); fall through and re-fetch.
            }
        }

        // The base URL is resolved inside the try: a missing BEACON_URL throws,
        // and that has to surface as a fetch failure the controller can answer,
        // not as an uncaught error.
        try {
            $url = $this->configProvider->getBeaconBaseUrl() . '/integrations/catalog';

            $query = $this->buildQuery($filters);
            if ($query !== '') {
                $url .= '?' . $query;
            }

            $response = $this->fetchStrategy->fetch(
                new FetchPayload($url, null, 'GET', ['Accept' => 'application/json'])
            );
        } catch (\Exception $e) {
            throw new IntegrationCatalogFetchException(
                \esc_html('Failed to connect to Beacon integration catalog: ' . $e->getMessage()),
                0,
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- chaining only.
                $e
            );
        }

        $status = $response->getStatus();
        if ($status < 200 || $status >= 300) {
            $reason = $this->describeFetchFailure($response);

            throw new IntegrationCatalogFetchException(
                \esc_html($reason !== null
                    ? "Beacon integration catalog request failed: {$reason}"
                    : "Beacon returned HTTP {$status} for the integration catalog."
            ));
        }

        try {
            $data = $response->getJson();
        } catch (\Exception $e) {
            throw new IntegrationCatalogFetchException(
                'Beacon returned invalid JSON for the integration catalog.',
                0,
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- chaining only.
                $e
            );
        }

        $result = [
            'facets' => is_array($data['facets'] ?? null) ? $data['facets'] : [],
            'integrations' => is_array($data['integrations'] ?? null) ? $data['integrations'] : [],
        ];

        $this->cache->set($cacheKey, $result, self::CACHE_TTL_SECONDS);

        return $result;
    }

    /**
     * Build a stable cache key for a filter set. Filters are sorted so requests
     * that differ only in param order share an entry.
     *
     * @param array<string, mixed> $filters
     */
    private function cacheKey(array $filters): string
    {
        ksort($filters);

        return 'integration_catalog_' . md5(serialize($filters));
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
