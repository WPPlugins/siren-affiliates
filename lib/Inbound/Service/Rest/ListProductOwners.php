<?php

namespace Siren\Inbound\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Inbound\Service\Services\ProductOwnerCatalogService;
use Siren\Inbound\Service\Services\ProductOwnershipService;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Users\Core\Enums\Capabilities;
use Siren\Users\Service\Middleware\RequiresCapabilityMiddlewareFactory;

/**
 * GET /product-owners: the products this organization sells through Stripe,
 * Shopify, or another inbound source, and the collaborators who own each one.
 *
 * Products come from the order lines Siren has recorded, newest first, plus
 * any product that has owners but has not sold yet. Owned products come
 * first.
 *
 * Response:
 * ```
 * {
 *   "sources": [{"slug": "shopify", "label": "Shopify"}, ...],
 *   "maxOwners": 10,
 *   "products": [{
 *     "source": "shopify", "sourceLabel": "Shopify", "productId": "632910392",
 *     "name": "IPod Nano - 8GB", "sku": "IPOD2008PINK", "lines": 3,
 *     "owners": [{"id": 4, "name": "Ada Lovelace", "email": "...", "status": "active"}]
 *   }, ...]
 * }
 * ```
 *
 * Product ownership is an Essentials feature, as on WordPress, and only an
 * admin manages it, as with every other link between a collaborator and a
 * record outside Siren.
 *
 * @see SetProductOwners
 */
class ListProductOwners implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected Response $response,
        protected ProductOwnerCatalogService $catalog,
        protected RequiresCapabilityMiddlewareFactory $capabilityMiddleware,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        try {
            $products = $this->catalog->products();
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('Something went wrong while loading products.', 500);
        }

        return $this->response->setJson([
            'sources' => $this->catalog->sources(),
            'maxOwners' => ProductOwnershipService::MAX_OWNERS,
            'products' => $products,
        ])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/product-owners';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->capabilityMiddleware->forCapability(Capabilities::ProductOwnership),
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Mapping::class),
        ];
    }
}
