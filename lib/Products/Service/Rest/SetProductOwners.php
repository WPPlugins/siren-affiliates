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
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Products\Core\Models\Product;
use Siren\Products\Core\Models\ProductOwner;
use Siren\Products\Service\Services\ProductCatalog;
use Siren\Products\Service\Services\ProductOwnership;
use Siren\Users\Core\Enums\Capabilities;
use Siren\Users\Service\Middleware\RequiresCapabilityMiddlewareFactory;
use Throwable;

/**
 * PUT /products/{id}/owners: replaces who earns from a product, on every
 * store that sells it. Body: `{"owners": [12, 15]}`, up to
 * {@see ProductOwner::MAX_PER_PRODUCT}. An empty list unlinks everyone.
 *
 * Needs the product ownership capability, as the old owner routes did.
 */
class SetProductOwners implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use AnswersProductErrors;

    public function __construct(
        protected Response $response,
        protected ProductCatalog $catalog,
        protected ProductOwnership $ownership,
        protected CollaboratorDatastore $collaborators,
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
        $owners = self::ownerIdsOrNull($request->getParam('owners'));

        if ($owners === null) {
            return $this->response->setError('owners must be a list of collaborator ids.', 400);
        }

        try {
            $product = $id === null ? null : $this->catalog->survivorOf($id);

            if ($product === null || !$this->catalog->reaches($product->getId())) {
                return $this->response->setError('That product doesn\'t exist.', 404);
            }

            $this->catalog->assertReachesEvery($product->getId());

            if ($owners !== [] && $this->collaborators->countAndWhere([['column' => 'id', 'operator' => 'IN', 'value' => $owners]]) !== count($owners)) {
                return $this->response->setError('Every owner must be a collaborator in your organization.', 422);
            }

            $this->ownership->replace($product->getId(), $owners);

            return $this->response->setJson(['product' => $this->catalog->one($product->getId())])->setStatus(200);
        } catch (Throwable $e) {
            return $this->answerError($e);
        }
    }

    public function getEndpoint(): string
    {
        return '/products/{id}/owners';
    }

    public function getMethod(): string
    {
        return Method::Put;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->capabilityMiddleware->forCapability(Capabilities::ProductOwnership),
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Product::class),
        ];
    }
}
