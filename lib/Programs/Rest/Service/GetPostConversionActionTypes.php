<?php

namespace Siren\Programs\Rest\Service;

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
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;
use Siren\Programs\Core\Interfaces\PostConversionActionStrategyProvider;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Rest\Service\Providers\ProgramsServiceConfigurationProvider;

/**
 * GET /programs/post-conversion-action-types
 *
 * Returns the list of registered {@see \Siren\Programs\Core\Interfaces\PostConversionActionStrategy}
 * implementations available on this install, for the operator UI to render the "Post-Conversion
 * Actions" Card on the program edit screen.
 *
 * Empty options array on Lite (no strategies registered) — clients render the section in its
 * empty state rather than hiding the card outright, so the operator knows the surface exists
 * but there's nothing tier-available for them to bind.
 */
class GetPostConversionActionTypes implements RegistryController, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected PostConversionActionStrategyProvider $strategyProvider;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        AuthPolicyEvaluatorService              $authPolicyEvaluatorService,
        Response                                $response,
        ProgramsServiceConfigurationProvider    $config,
        CurrentContextResolverStrategy          $contextResolverStrategy,
        PostConversionActionStrategyProvider    $strategyProvider,
        ResponseNormalizerInterceptor           $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor        $opportunityIdResponseInterceptor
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
        return '/post-conversion-action-types';
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Program::class),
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
