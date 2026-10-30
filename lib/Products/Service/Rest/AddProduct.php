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
use Siren\StoreRecords\Core\Support\StoreIdentityFields;
use Siren\StoreRecords\Service\Services\StoreIntegrations;
use Throwable;

/**
 * POST /products: adds a store's product Siren hasn't heard of yet, such as a
 * Stripe product that hasn't sold. Body:
 * `{"propertyId": 7, "integration": "stripe", "platformId": "prod_9", "name": "Gold plan"}`.
 * A product Siren already has answers as it is. An integration the store
 * doesn't run answers 422, so no product is tied to a store that can't sell it.
 */
class AddProduct implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersProductErrors;

    public function __construct(
        protected Response $response,
        protected ProductCatalog $catalog,
        protected ProductRecordService $records,
        protected StoreIntegrations $stores,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $propertyId = $request->getParam('propertyId') ?? 0;
        $integration = $request->getParam('integration');
        $platformId = $request->getParam('platformId');
        $name = $request->getParam('name');

        if (!is_numeric($propertyId) || (int) $propertyId < 0 || !is_string($integration) || preg_match('/^[a-z0-9_-]{1,50}\z/', $integration) !== 1) {
            return $this->response->setError('Name the store as propertyId and integration.', 400);
        }

        if (!is_scalar($platformId) || trim((string) $platformId) === '' || mb_strlen(trim((string) $platformId)) > StoreIdentityFields::PLATFORM_ID_LENGTH) {
            return $this->response->setError('platformId must be the store\'s id for the product.', 400);
        }

        if (!is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > Product::NAME_LENGTH) {
            return $this->response->setError('name must be text of 1 to ' . Product::NAME_LENGTH . ' characters.', 400);
        }

        $accessible = $this->catalog->accessiblePropertyIds();

        if ($accessible !== null && !in_array((int) $propertyId, $accessible, true)) {
            return $this->response->setError('You can\'t add products to that store.', 403);
        }

        try {
            if (!$this->stores->runs((int) $propertyId, $integration)) {
                return $this->response->setError(sprintf('That store doesn\'t run the "%s" integration.', $integration), 422);
            }

            $listing = $this->records->ensure((int) $propertyId, $integration, trim((string) $platformId), trim($name), '', false);

            if ($listing === null) {
                return $this->response->setError('platformId must be the store\'s id for the product.', 400);
            }

            if ($listing->getName() === '') {
                $listing = $this->records->nameListing($listing, trim($name));
            }

            return $this->response->setJson(['product' => $this->catalog->one($listing->getProductId())])->setStatus(201);
        } catch (Throwable $e) {
            return $this->answerError($e);
        }
    }

    public function getEndpoint(): string
    {
        return '/products';
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Product::class)];
    }
}
