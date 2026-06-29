<?php

namespace Siren\Docs\Core\Interfaces;

use Siren\Vendor\PHPNomad\Fetch\Models\FetchPayload;
use Siren\Docs\Core\Models\DocumentationHttpResponse;

/**
 * Transport abstraction for documentation HTTP requests.
 *
 * Keeps docs-domain code platform-agnostic while allowing the WordPress build
 * to use the WordPress HTTP API under the hood.
 */
interface DocumentationHttpClient
{
    /**
     * Fetches a remote documentation resource.
     *
     * @param FetchPayload $payload
     * @return DocumentationHttpResponse
     */
    public function fetch(FetchPayload $payload): DocumentationHttpResponse;
}
