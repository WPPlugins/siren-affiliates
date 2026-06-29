<?php

namespace Siren\WordPress\Docs\Strategies;

use Siren\Vendor\PHPNomad\Fetch\Models\FetchPayload;
use Siren\Docs\Core\Interfaces\DocumentationHttpClient;
use Siren\Docs\Core\Models\DocumentationHttpResponse;

/**
 * WordPress HTTP client for documentation fetches.
 */
final class WordPressDocumentationHttpClient implements DocumentationHttpClient
{
    /**
     * @inheritDoc
     */
    public function fetch(FetchPayload $payload): DocumentationHttpResponse
    {
        $url = $payload->getUrl();
        $params = $payload->getParams();

        if (!empty($params)) {
            $url = add_query_arg($params, $url);
        }

        $response = wp_remote_request($url, [
            'method' => $payload->getMethod(),
            'headers' => $payload->getHeaders(),
            'body' => $payload->getBody(),
            'timeout' => 30,
        ]);

        if (is_wp_error($response)) {
            return new DocumentationHttpResponse(500, $response->get_error_message());
        }

        return new DocumentationHttpResponse(
            (int) wp_remote_retrieve_response_code($response),
            (string) wp_remote_retrieve_body($response)
        );
    }
}
