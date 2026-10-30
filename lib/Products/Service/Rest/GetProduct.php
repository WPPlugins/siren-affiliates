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
use Throwable;

/**
 * GET /products/{id}: one product with its listings and owners. A merged
 * product's id answers with the product it was merged into, and says so in
 * `mergedFrom`.
 */
class GetProduct implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersProductErrors;

    public function __construct(
        protected Response $response,
        protected ProductCatalog $catalog,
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

        if ($id === null) {
            return $this->response->setError('That product doesn\'t exist.', 404);
        }

        try {
            $product = $this->catalog->one($id);
        } catch (Throwable $e) {
            return $this->answerError($e);
        }

        return $product === null
            ? $this->response->setError('That product doesn\'t exist.', 404)
            : $this->response->setJson(['product' => $product])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/products/{id}';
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
