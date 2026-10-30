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
use Siren\Products\Core\Datastores\Product\Interfaces\ProductDatastore;
use Siren\Products\Core\Models\Product;
use Siren\Products\Service\Services\ProductCatalog;
use Throwable;

/**
 * PATCH /products/{id}: renames a Siren product. Body: `{"name": "Hoodie"}`.
 * Each store keeps its own name for it.
 */
class RenameProduct implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersProductErrors;

    public function __construct(
        protected Response $response,
        protected ProductCatalog $catalog,
        protected ProductDatastore $products,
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
        $name = $request->getParam('name');

        if (!is_string($name) || trim($name) === '' || mb_strlen(trim($name)) > Product::NAME_LENGTH) {
            return $this->response->setError('name must be text of 1 to ' . Product::NAME_LENGTH . ' characters.', 400);
        }

        try {
            $product = $id === null ? null : $this->catalog->survivorOf($id);

            if ($product === null || !$this->catalog->reaches($product->getId())) {
                return $this->response->setError('That product doesn\'t exist.', 404);
            }

            $this->catalog->assertReachesEvery($product->getId());

            $this->products->update($product->getId(), ['name' => trim($name)]);

            return $this->response->setJson(['product' => $this->catalog->one($product->getId())])->setStatus(200);
        } catch (Throwable $e) {
            return $this->answerError($e);
        }
    }

    public function getEndpoint(): string
    {
        return '/products/{id}';
    }

    public function getMethod(): string
    {
        return Method::Patch;
    }

    public function getMiddleware(Request $request): array
    {
        return [$this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Product::class)];
    }
}
