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
use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Inbound\Service\Services\TestSaleEraser;
use Siren\Transactions\Core\Models\Transaction;

/**
 * DELETE /test-sales/{id} — deletes one test sale an API call sent.
 *
 * It takes back a merchant's first call without touching the test sales an
 * admin sent or a store's test mode made, which DELETE /test-sales would
 * remove too. The answer says how many were deleted, so one that is already
 * gone, or that isn't an API call's test sale, answers 0.
 *
 * @see TestSaleEraser::eraseApiSale()
 */
class DeleteTestSale implements Controller, HasMiddleware, RunsInUnitOfWork
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected Response $response,
        protected TestSaleEraser $eraser,
        protected LoggerStrategy $logger,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolverStrategy
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolverStrategy;
    }

    /** @inheritDoc */
    public function getResponse(Request $request): Response
    {
        try {
            $erased = $this->eraser->eraseApiSale((int) $request->getParam('id'));

            return $this->response->setJson(['deleted' => $erased ? 1 : 0])->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('The test sale could not be deleted. Nothing was removed.', 500);
        }
    }

    /** @inheritDoc */
    public function getMethod(): string
    {
        return Method::Delete;
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return '/test-sales/{id}';
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Delete, Transaction::class),
        ];
    }
}
