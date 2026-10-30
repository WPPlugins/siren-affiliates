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
 * POST /products/{id}/matches/{matchId}/dismiss: "Not the same". Siren
 * never suggests the pair again, whatever signal they come to share.
 */
class DismissProductMatch implements Controller, HasMiddleware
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

            $this->catalog->assertReachesEvery($product->getId());

            $matchId = self::idOrNull($request->getParam('matchId'));

            if ($matchId === null) {
                return $this->response->setError('That suggestion doesn\'t exist.', 404);
            }

            $this->merges->dismiss($product->getId(), $matchId);

            return $this->response->setJson(['matches' => $this->merges->matchesOf($product->getId())])->setStatus(200);
        } catch (Throwable $e) {
            return $this->answerError($e);
        }
    }

    public function getEndpoint(): string
    {
        return '/products/{id}/matches/{matchId}/dismiss';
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
