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
use Siren\Products\Service\Services\ProductCatalog;
use Siren\Products\Service\Services\ProductMerges;
use Siren\Users\Core\Enums\Capabilities;
use Siren\Users\Service\Middleware\RequiresCapabilityMiddlewareFactory;
use Throwable;

/**
 * POST /products/{id}/listings/{listingId}/split: "Split off". The store's
 * listing becomes a product of its own, with a copy of the owners and the
 * sale lines sold through it. Answers 201 with the new product.
 */
class SplitProductListing implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersProductErrors;

    public function __construct(
        protected Response $response,
        protected ProductCatalog $catalog,
        protected ProductMerges $merges,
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
        $id = self::idOrNull($request->getParam('id'));

        try {
            $product = $id === null ? null : $this->catalog->survivorOf($id);

            if ($product === null || !$this->catalog->reaches($product->getId())) {
                return $this->response->setError('That product doesn\'t exist.', 404);
            }

            $listingId = self::idOrNull($request->getParam('listingId'));

            if ($listingId === null) {
                return $this->response->setError('That listing doesn\'t exist.', 404);
            }

            $newId = $this->merges->split($product->getId(), $listingId);

            return $this->response->setJson(['product' => $this->catalog->one($newId)])->setStatus(201);
        } catch (Throwable $e) {
            return $this->answerError($e);
        }
    }

    public function getEndpoint(): string
    {
        return '/products/{id}/listings/{listingId}/split';
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->capabilityMiddleware->forCapability(Capabilities::ProductOwnership),
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Product::class),
        ];
    }
}
