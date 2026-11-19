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
use Siren\Core\Service\Interfaces\RegistryController;
use Siren\Engagements\Core\Interfaces\EngagementTriggerStrategyProviderService;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Engagements\Core\Services\ConfiguredTriggers;
use Siren\Engagements\Service\Providers\EngagementsServiceConfigurationProvider;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for retrieving available engagement trigger types.
 *
 * Endpoint: GET /engagements/types
 *
 * Returns the list of registered engagement trigger strategies that can be
 * enabled for programs. Each option includes:
 * - id: The unique identifier for the engagement type
 * - name: Human-readable name for display
 *
 * Example response:
 * {
 *   "options": [
 *     { "id": "referredSiteVisit", "name": "Referred Site Visit" },
 *     { "id": "couponCodeUsed", "name": "Coupon Code Used" },
 *     ...
 *   ]
 * }
 *
 * @see \Siren\Engagements\Core\Interfaces\EngagementTriggerStrategy
 */
class GetEngagementTypes implements RegistryController, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected EngagementTriggerStrategyProviderService $strategyProvider;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        Response $response,
        EngagementsServiceConfigurationProvider $config,
        CurrentContextResolverStrategy $contextResolverStrategy,
        EngagementTriggerStrategyProviderService $strategyProvider,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $contextResolverStrategy;
        $this->strategyProvider = $strategyProvider;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Retrieves all registered engagement trigger types.
     *
     * @param Request $request The HTTP request
     * @return Response Response containing engagement types (transformed by interceptor)
     */
    public function getResponse(Request $request): Response
    {
        // A strategy that stands for triggers the org set up, such as its own
        // events, is offered as each of them.
        $this->response->setJson(ConfiguredTriggers::options($this->strategyProvider->getAll(), true))->setStatus(200);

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
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Engagement::class)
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
