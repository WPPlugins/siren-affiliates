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
use Siren\Distributions\Core\Interfaces\PostAllocationActionStrategyProvider;
use Siren\Distributions\Core\Models\Distributor;
use Siren\Distributions\Service\Providers\DistributorsServiceConfigurationProvider;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET /distributors/post-allocation-action-types
 *
 * Returns the list of registered {@see \Siren\Distributions\Core\Interfaces\PostAllocationActionStrategy}
 * implementations available on this install. Twin of
 * {@see \Siren\Programs\Service\Rest\GetPostConversionActionTypes} on the program side.
 *
 * Empty options array on installs with no registered strategies — clients render the section
 * in its empty state.
 */
class GetPostAllocationActionTypes implements RegistryController, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected PostAllocationActionStrategyProvider $strategyProvider;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        AuthPolicyEvaluatorService                  $authPolicyEvaluatorService,
        Response                                    $response,
        DistributorsServiceConfigurationProvider    $config,
        CurrentContextResolverStrategy              $contextResolverStrategy,
        PostAllocationActionStrategyProvider        $strategyProvider,
        ResponseNormalizerInterceptor               $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor            $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $contextResolverStrategy;
        $this->strategyProvider = $strategyProvider;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    public function getResponse(Request $request): Response
    {
        $this->response->setJson($this->strategyProvider->getAll())->setStatus(200);

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    protected function getEndpointTail(): string
    {
        return '/post-allocation-action-types';
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Distributor::class),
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
