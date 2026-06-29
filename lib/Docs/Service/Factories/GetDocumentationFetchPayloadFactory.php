<?php

namespace Siren\Docs\Service\Factories;

use Siren\Vendor\PHPNomad\Fetch\Models\FetchPayload;
use Siren\Vendor\PHPNomad\Fetch\Models\FetchPayloadBuilder;
use Siren\Vendor\PHPNomad\Http\Enums\Method;

/**
 * Builds the fetch payload for retrieving a single documentation page.
 *
 * @see \Siren\Docs\Service\Services\DocumentationFetchService
 */
final class GetDocumentationFetchPayloadFactory
{
    private const API_BASE_URL = 'https://www.sirenaffiliates.com/documentation';

    /**
     * Builds the payload for a documentation markdown request.
     *
     * @param string $slug
     * @return FetchPayload
     */
    public function getPayload(string $slug): FetchPayload
    {
        return (new FetchPayloadBuilder())
            ->setMethod(Method::Get)
            ->setUrl(self::API_BASE_URL . '/' . ltrim($slug, '/'))
            ->setParam('format', 'md')
            ->setHeader('Accept', 'text/markdown')
            ->build();
    }
}
