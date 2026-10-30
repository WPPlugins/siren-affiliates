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
use Siren\Inbound\Core\Exceptions\PropertyRequiredException;
use Siren\Validations\Core\IsWholeNumber;
use Siren\Inbound\Service\Services\ProductOwnerCatalogService;
use Siren\Mappings\Core\Services\ProductOwnerService;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Users\Core\Enums\Capabilities;
use Siren\Users\Service\Middleware\RequiresCapabilityMiddlewareFactory;

/**
 * GET /product-owners: the products this organization sells, on every
 * platform, and the collaborators who own each one.
 *
 * Every platform's products are listed the same way. Siren\Vendor\Stripe's and Shopify's
 * come from the order lines Siren has recorded, newest first, plus any product
 * that has owners but has not sold yet. Each commerce integration of a
 * connected property (WooCommerce, Easy Digital Downloads, North Commerce,
 * LifterLMS, LearnDash and Gravity Forms) is a source too, and its products come from the catalog the
 * property sent, so a property lists products that have never sold. Owned
 * products come first.
 *
 * Query:
 *
 * - `search` matches a product's name, id or SKU, or an owner's name or
 *   email. It also narrows what is read from a property's catalog, which can
 *   hold thousands of products. A property's products that have owners are
 *   always read.
 * - `propertyId` lists one Property's sources and products only.
 * - `platform`, such as `edd` or `shopify`, lists one platform's only.
 * - `source` lists one source only. The plain slug of a source that is on one
 *   Property means that Property's. When it is on several, the request
 *   answers 409 and names them.
 * - `page` and `perPage` page the list. Without them the first
 *   {@see ProductOwnerCatalogService::DEFAULT_PER_PAGE} products are listed.
 *
 * Response:
 * ```
 * {
 *   "sources": [{"slug": "shopify@property:3", "label": "Shopify", "kind": "inbound", "platform": "shopify",
 *                "platformLabel": "Shopify", "propertyId": 3, "propertyLabel": "Acme", "productIdFormat": "whole-number"},
 *               {"slug": "edd@property:5", "label": "Acme Shop", "kind": "property", "platform": "edd",
 *                "platformLabel": "Easy Digital Downloads", "propertyId": 5, "propertyLabel": "Acme Shop", "productIdFormat": "whole-number"}, ...],
 *   "maxOwners": 10,
 *   "total": 42, "page": 1, "perPage": 25,
 *   "products": [{
 *     "source": "shopify@property:3", "sourceLabel": "Shopify", "platform": "shopify", "platformLabel": "Shopify",
 *     "propertyId": 3, "propertyLabel": "Acme", "productId": "632910392",
 *     "name": "IPod Nano - 8GB", "sku": "IPOD2008PINK", "lines": 3,
 *     "productType": null, "status": null, "editUrl": null,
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
            $source = $request->getParam('source');
            $search = $request->getParam('search');
            $source = is_string($source) ? $source : '';
            $propertyId = IsWholeNumber::parse($request->getParam('propertyId'));
            $platform = $request->getParam('platform');
            $platform = is_string($platform) ? trim($platform) : '';
            $page = IsWholeNumber::parse($request->getParam('page'));
            $perPage = IsWholeNumber::parse($request->getParam('perPage'));
            $page = $page !== null && $page > 0 ? $page : 1;
            $perPage = $perPage !== null && $perPage > 0 ? min($perPage, ProductOwnerCatalogService::MAX_PRODUCTS) : ProductOwnerCatalogService::DEFAULT_PER_PAGE;
            $propertyId = $propertyId !== null && $propertyId > 0 ? $propertyId : null;
            $source = $this->catalog->resolveSource($source);
            $listed = $this->catalog->page(is_string($search) ? trim($search) : '', $source, $propertyId, $platform, $page, $perPage);
            $sources = $this->catalog->sources();

            if ($propertyId !== null) {
                $sources = array_values(array_filter($sources, static fn(array $row): bool => ($row['propertyId'] ?? null) === $propertyId));
            }
        } catch (PropertyRequiredException $e) {
            return $this->response->setError($e->getMessage(), 409);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('Something went wrong while loading products.', 500);
        }

        return $this->response->setJson([
            'sources' => $sources,
            'maxOwners' => ProductOwnerService::MAX_OWNERS,
            'total' => $listed['total'],
            'page' => $page,
            'perPage' => $perPage,
            'products' => $listed['products'],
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
