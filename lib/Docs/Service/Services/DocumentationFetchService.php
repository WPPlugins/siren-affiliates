<?php

namespace Siren\Docs\Service\Services;

use Siren\Vendor\PHPNomad\Cache\Exceptions\CachedItemNotFoundException;
use Siren\Docs\Core\Interfaces\DocumentationHttpClient;
use Siren\Docs\Core\Models\Documentation;
use Siren\Docs\Service\Factories\GetDocumentationFetchPayloadFactory;
use Siren\Docs\Service\Exceptions\DocumentationNotFoundException;
use Siren\Docs\Service\Exceptions\DocumentationFetchException;
use Siren\Docs\Service\Strategies\TransientCacheStrategy;

/**
 * Service for fetching documentation from the external Astro content API.
 *
 * Handles:
 * - Fetching markdown from sirenaffiliates.com via content negotiation
 * - Caching responses for 24 hours using transient cache
 *
 * @see \Siren\Docs\Service\Services\DocumentationTransformer
 */
class DocumentationFetchService
{
    private const CACHE_TTL_SECONDS = 86400; // 24 hours

    protected TransientCacheStrategy $cacheStrategy;
    protected DocumentationTransformer $transformer;
    protected DocumentationHttpClient $httpClient;
    protected GetDocumentationFetchPayloadFactory $fetchPayloadFactory;

    public function __construct(
        TransientCacheStrategy $cacheStrategy,
        DocumentationTransformer $transformer,
        DocumentationHttpClient $httpClient,
        GetDocumentationFetchPayloadFactory $fetchPayloadFactory
    ) {
        $this->cacheStrategy = $cacheStrategy;
        $this->transformer = $transformer;
        $this->httpClient = $httpClient;
        $this->fetchPayloadFactory = $fetchPayloadFactory;
    }

    /**
     * Fetches a documentation item by slug.
     *
     * @param string $slug The documentation slug (e.g. "general/what-is-a-collaborator")
     * @return Documentation
     * @throws DocumentationNotFoundException If the documentation doesn't exist
     * @throws DocumentationFetchException If there's an error fetching from the API
     */
    public function getBySlug(string $slug): Documentation
    {
        $cacheKey = 'doc_' . $slug;

        // Try to get from cache first
        if ($this->cacheStrategy->exists($cacheKey)) {
            try {
                return $this->cacheStrategy->get($cacheKey);
            } catch (CachedItemNotFoundException $e) {
                // Cache miss, fetch from API
            }
        }

        // Fetch from API
        $documentation = $this->fetchFromApi($slug);

        // Cache the result
        $this->cacheStrategy->set($cacheKey, $documentation, self::CACHE_TTL_SECONDS);

        return $documentation;
    }

    /**
     * Fetches documentation from the Astro content API.
     *
     * The API returns raw markdown with YAML frontmatter. The Content-Type is text/markdown.
     *
     * @param string $slug The documentation slug
     * @return Documentation
     * @throws DocumentationNotFoundException
     * @throws DocumentationFetchException
     */
    protected function fetchFromApi(string $slug): Documentation
    {
        $response = $this->httpClient->fetch($this->fetchPayloadFactory->getPayload($slug));
        $body = $response->getBody();
        $statusCode = $response->getStatus();

        if ($statusCode === 404) {
            throw new DocumentationNotFoundException(\esc_html("Documentation with slug '{$slug}' not found"));
        }

        if ($statusCode !== 200) {
            throw new DocumentationFetchException(
                \esc_html("Failed to fetch documentation: HTTP {$statusCode}"
            ));
        }

        if (empty($body)) {
            throw new DocumentationFetchException('Empty response from documentation API');
        }

        return $this->transformer->transform($slug, $body);
    }
}
