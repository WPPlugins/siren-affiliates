<?php

namespace Siren\Distributions\Service\Rest;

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
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Core\Service\Interfaces\RegistryController;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Distributions\Service\Providers\DistributorsServiceConfigurationProvider;
use Siren\Metrics\Core\Interfaces\MetricCalculationStrategyProviderService;

/**
 * GET /distributors/calculations
 *
 * Lists registered metric calculation strategies. The distributor-edit
 * screen consumes this to populate the calculation-strategy picker for
 * each metric type. Mirror of {@see \Siren\Engagements\Service\Rest\GetEngagementCalculations}.
 *
 * Example response:
 * {
 *   "options": [
 *     {
 *       "id": "fixed",
 *       "name": "Fixed Points",
 *       "description": "Award a fixed number of points...",
 *       "requiredArgs": ["value"]
 *     }
 *   ]
 * }
 */
class GetMetricCalculations implements RegistryController, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected MetricCalculationStrategyProviderService $calculations;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;

    public function __construct(
        AuthPolicyEvaluatorService                $authPolicyEvaluatorService,
        Response                                  $response,
        DistributorsServiceConfigurationProvider  $config,
        CurrentContextResolverStrategy            $contextResolverStrategy,
        MetricCalculationStrategyProviderService  $calculations,
        ResponseNormalizerInterceptor             $responseNormalizerInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $contextResolverStrategy;
        $this->calculations = $calculations;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
    }

    public function getResponse(Request $request): Response
    {
        $this->response->setJson($this->calculations->getAll())->setStatus(200);
        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    protected function getEndpointTail(): string
    {
        return '/calculations';
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Distributor::class)
        ];
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new RegistryResponseInterceptor(),
            $this->responseNormalizerInterceptor,
        ];
    }
}
