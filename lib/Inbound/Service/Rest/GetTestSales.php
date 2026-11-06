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
use Siren\Inbound\Service\Services\TestSaleService;
use Siren\Transactions\Core\Models\Transaction;

/**
 * GET /test-sales — how many test sales the organization has, so the screen
 * that sends them can offer to delete them.
 *
 * With `source`, the answer also holds `recent`, the last ten test sales an API
 * call sent from that source, newest first, and `latest`, the newest of them
 * or null, so the sender can watch them arrive. Without `source`, `recent=1`
 * asks for the organization's last ten test sales of any kind, newest first.
 *
 * @see TestSaleService
 */
class GetTestSales implements Controller, HasMiddleware
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected Response $response,
        protected TestSaleService $testSales,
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
            $source = $request->getParam('source');
            $answer = ['count' => $this->testSales->count()];

            if (is_string($source) && $source !== '') {
                $answer['recent'] = $this->testSales->recentFromApi($source);
                $answer['latest'] = $answer['recent'][0] ?? null;
            } elseif ($request->getParam('recent')) {
                $answer['recent'] = $this->testSales->recent();
            }

            return $this->response->setJson($answer)->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            return $this->response->setError('The test sales could not be counted.', 500);
        }
    }

    /** @inheritDoc */
    public function getMethod(): string
    {
        return Method::Get;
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
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Transaction::class),
        ];
    }
}
