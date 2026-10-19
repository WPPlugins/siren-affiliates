<?php

namespace Siren\Incentives\Rest\Service;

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
use Siren\Incentives\Core\Interfaces\IncentiveStorageService;
use Siren\Incentives\Rest\Service\Providers\IncentivesServiceConfigurationProvider;
use Siren\Programs\Core\Models\Program;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for retrieving available incentive types.
 *
 * Endpoint: GET /incentives/types
 *
 * Returns the list of registered incentive types that determine how rewards
 * are calculated. Each option includes:
 * - id: The unique identifier for the incentive type
 * - name: Human-readable name for display
 *
 * Example response:
 * {
 *   "options": [
 *     { "id": "saleFixedPerTransaction", "name": "Fixed Per Transaction" },
 *     { "id": "saleTransactionPercentage", "name": "Transaction Percentage" },
 *     ...
 *   ]
 * }
 *
 * @see \Siren\Incentives\Core\Interfaces\Incentive
 */
class GetIncentiveTypes implements RegistryController, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected IncentiveStorageService $incentiveStorage;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        Response $response,
        IncentivesServiceConfigurationProvider $config,
        CurrentContextResolverStrategy $contextResolverStrategy,
        IncentiveStorageService $incentiveStorage,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $contextResolverStrategy;
        $this->incentiveStorage = $incentiveStorage;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Retrieves all registered incentive types.
     *
     * @param Request $request The HTTP request
     * @return Response Response containing incentive types (transformed by interceptor)
     */
    public function getResponse(Request $request): Response
    {
        $this->response->setJson($this->incentiveStorage->getAll())->setStatus(200);

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    protected function getEndpointTail(): string
    {
        return '/types';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Program::class)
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
