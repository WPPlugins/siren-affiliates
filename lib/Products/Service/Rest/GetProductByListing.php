<?php

namespace Siren\Products\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Products\Core\Models\Product;
use Siren\Products\Core\Services\ProductRecordService;
use Siren\Products\Service\Services\ProductCatalog;
use Siren\Products\Core\Interfaces\ProductPropertyScope;
use Throwable;

/**
 * GET /products/listing: the Siren product a store's listing belongs to,
 * found by `integration` and `platformId` at `propertyId`. A connected site
 * always asks about its own Property, whatever it sends, so its product
 * panel can show the product's owners and the other stores that sell it.
 * Answers `{"product": null}` for a listing Siren doesn't know yet.
 */
class GetProductByListing implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersProductErrors;

    public function __construct(
        protected Response $response,
        protected ProductCatalog $catalog,
        protected ProductRecordService $records,
        protected ProductPropertyScope $properties,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $integration = $request->getParam('integration');
        $platformId = $request->getParam('platformId');
        $propertyId = $this->properties->writePropertyId() ?? (int) ($request->getParam('propertyId') ?? 0);

        if (!is_string($integration) || preg_match('/^[a-z0-9_-]{1,50}\z/', $integration) !== 1 || !is_scalar($platformId) || trim((string) $platformId) === '') {
            return $this->response->setError('Name the listing by integration and platformId.', 400);
        }

        try {
            $listing = $this->records->find($propertyId, $integration, trim((string) $platformId));
            $product = $listing === null ? null : $this->catalog->one($listing->getProductId());
        } catch (Throwable $e) {
            return $this->answerError($e);
        }

        return $this->response->setJson(['product' => $product])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/products/listing';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Product::class)];
    }
}
