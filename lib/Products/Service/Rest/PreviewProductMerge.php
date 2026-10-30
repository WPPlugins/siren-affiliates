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
 * POST /products/merge/preview: what a merge would ask before it runs.
 * Body: `{"survivorId": 7, "productIds": [9, 12]}`. Answers the open
 * questions, such as what happens to the owners, and the names the
 * survivor may take. Writes nothing.
 */
class PreviewProductMerge implements Controller, HasMiddleware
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
        try {
            $products = $this->productsOf($request);

            if ($products === null) {
                return $this->response->setError('Pick products that exist to merge.', 404);
            }

            return $this->response->setJson($this->merges->preview($products[0], $products[1]))->setStatus(200);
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
        return '/products/merge/preview';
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
