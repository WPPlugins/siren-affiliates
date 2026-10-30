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
 * DELETE /test-sales — deletes every test sale and everything it made.
 *
 * Real sales are never touched. The answer says how many test sales were
 * deleted. One unit of work covers it, so a failure keeps them all.
 *
 * @see TestSaleEraser
 */
class DeleteTestSales implements Controller, HasMiddleware, RunsInUnitOfWork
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
            return $this->response->setJson(['deleted' => $this->eraser->eraseAll()])->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('The test sales could not be deleted. Nothing was removed.', 500);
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
        return '/test-sales';
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Delete, Transaction::class),
        ];
    }
}
