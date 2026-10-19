<?php

namespace Siren\Transactions\Rest\Service;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Core\Service\Interceptors\RegistryResponseInterceptor;
use Siren\Core\Service\Interfaces\RegistryController;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Service\Datastores\TransactionSourceProvider;
use Siren\Transactions\Rest\Service\Providers\TransactionsServiceConfigurationProvider;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for retrieving available transaction sources.
 *
 * Endpoint: GET /transactions/sources
 *
 * Returns the list of registered transaction sources based on active integrations.
 * Each option includes:
 * - id: The unique source type identifier (e.g., 'wc_order')
 * - name: Human-readable name for display (e.g., 'WooCommerce')
 *
 * Example response:
 * {
 *   "options": [
 *     { "id": "wc_order", "name": "WooCommerce" },
 *     { "id": "gf_form", "name": "Gravity Forms" },
 *     ...
 *   ]
 * }
 *
 * @see \Siren\Transactions\Core\Models\TransactionSource
 */
class GetTransactionSources implements RegistryController, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected TransactionSourceProvider $transactionSourceProvider;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        Response $response,
        TransactionsServiceConfigurationProvider $config,
        CurrentContextResolverStrategy $contextResolverStrategy,
        TransactionSourceProvider $transactionSourceProvider,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $contextResolverStrategy;
        $this->transactionSourceProvider = $transactionSourceProvider;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Retrieves all registered transaction sources.
     *
     * @param Request $request The HTTP request.
     * @return Response Response containing transaction sources (transformed by interceptor).
     */
    public function getResponse(Request $request): Response
    {
        $this->response->setJson($this->transactionSourceProvider->getTransactionSources())->setStatus(200);

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    protected function getEndpointTail(): string
    {
        return '/sources';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Transaction::class)
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new RegistryResponseInterceptor(), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor,
        ];
    }
}
