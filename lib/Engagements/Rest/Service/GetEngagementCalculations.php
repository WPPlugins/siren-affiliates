<?php

namespace Siren\Engagements\Rest\Service;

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
use Siren\Engagements\Core\Interfaces\EngagementCalculationStrategyProviderService;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Engagements\Service\Providers\EngagementsServiceConfigurationProvider;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET /engagements/calculations
 *
 * Lists registered engagement calculation strategies. The program-edit
 * screen consumes this to populate the calculation-strategy picker for
 * each engagement type. Each option includes the required arg keys so
 * the picker can render the right per-arg inputs.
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
class GetEngagementCalculations implements RegistryController, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected EngagementCalculationStrategyProviderService $calculations;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        Response                                 $response,
        EngagementsServiceConfigurationProvider  $config,
        CurrentContextResolverStrategy           $contextResolverStrategy,
        EngagementCalculationStrategyProviderService $calculations,
        ResponseNormalizerInterceptor            $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor         $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $contextResolverStrategy;
        $this->calculations = $calculations;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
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
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Engagement::class)
        ];
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new RegistryResponseInterceptor(),
            $this->responseNormalizerInterceptor,
            $this->opportunityIdResponseInterceptor,
        ];
    }
}
