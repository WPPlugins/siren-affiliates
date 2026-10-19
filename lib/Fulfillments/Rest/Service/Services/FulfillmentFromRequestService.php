<?php

namespace Siren\Fulfillments\Rest\Service\Services;

use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Fulfillments\Core\Models\Builder\FulfillmentBuilder;

/**
 * Service for extracting fulfillment attributes from HTTP requests.
 *
 * Uses FulfillmentBuilder to construct an attribute array from request parameters.
 *
 * @see \Siren\Fulfillments\Core\Models\Builder\FulfillmentBuilder
 */
class FulfillmentFromRequestService
{
    /**
     * Extracts fulfillment attributes from the given request.
     *
     * @param Request $request The HTTP request containing fulfillment parameters
     * @return array<string, mixed> The fulfillment attributes as an associative array
     */
    public function getFulfillmentAttributes(Request $request): array
    {
        return (new FulfillmentBuilder())
            ->setStatus($request->getParam('status'))
            ->build();
    }
}
