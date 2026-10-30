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
 * POST /products/merge: merges products into the survivor, in one go.
 * Body: `{"survivorId": 7, "productIds": [9, 12], "owners": "combine",
 * "name": "Blue hoodie"}`. `owners` answers the owner question when the
 * products' owners differ: `combine`, offered while everyone fits the cap,
 * or `survivor`. `name` renames the survivor, and is optional.
 *
 * Answers 200 with the survivor, or 409 with the questions still open.
 */
class MergeProducts implements Controller, HasMiddleware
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
        $owners = $request->getParam('owners');
        $name = $request->getParam('name');

        if ($owners !== null && !is_string($owners)) {
            return $this->response->setError('owners must be combine or survivor.', 400);
        }

        if ($name !== null && !is_string($name)) {
            return $this->response->setError('name must be text.', 400);
        }

        try {
            $products = $this->productsOf($request);

            if ($products === null) {
                return $this->response->setError('Pick products that exist to merge.', 404);
            }

            $survivorId = $this->merges->merge($products[0], $products[1], $owners, $name);

            return $this->response->setJson(['product' => $this->catalog->one($survivorId)])->setStatus(200);
        } catch (Throwable $e) {
            return $this->answerError($e);
        }
    }

    /**
     * The products a merge names: the survivor and the ones merged into it,
     * each reachable by the member.
     *
     * @return array{0: int, 1: list<int>}|null Null when a product is missing or out of reach.
     */
    protected function productsOf(Request $request): ?array
    {
        $survivorId = self::idOrNull($request->getParam('survivorId'));
        $mergedIds = self::ownerIdsOrNull($request->getParam('productIds'));

        if ($survivorId === null || $mergedIds === null) {
            return null;
        }

        foreach ([$survivorId, ...$mergedIds] as $productId) {
            if (!$this->catalog->reaches($productId)) {
                return null;
            }
        }

        return [$survivorId, $mergedIds];
    }

    public function getEndpoint(): string
    {
        return '/products/merge';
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
