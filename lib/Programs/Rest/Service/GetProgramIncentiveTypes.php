<?php

namespace Siren\Programs\Rest\Service;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Rest\Service\Providers\ProgramsServiceConfigurationProvider;
use Siren\Incentives\Core\Interfaces\IncentiveResolver;
use Siren\Incentives\Core\Interfaces\IncentiveResolverStorageService;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

class GetProgramIncentiveTypes implements Controller, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected IncentiveResolverStorageService $incentiveResolvers;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(AuthPolicyEvaluatorService $authPolicyEvaluatorService, Response $response, ProgramsServiceConfigurationProvider $config, CurrentContextResolverStrategy $contextResolverStrategy, IncentiveResolverStorageService $incentiveResolvers, ResponseNormalizerInterceptor $responseNormalizerInterceptor, OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor)
    {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->incentiveResolvers = $incentiveResolvers;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $contextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Returns a list of available incentive types (resolvers) for programs.
     *
     * Retrieves all registered incentive resolvers from the storage service and formats them as options with ID and name for the API response.
     *
     * @param Request $request The HTTP request object (unused in current implementation).
     * @return Response Response with status 200 and JSON containing an 'options' array of incentive type objects with 'id' and 'name' keys.
     *
     * @see IncentiveResolverStorageService::getResolvers()
     */
    public function getResponse(Request $request): Response
    {
        $this->response->setStatus(200);
        $resolvers = array_values($this->incentiveResolvers->getResolvers());
        $this->response->setJson([
            'options' => Arr::map($resolvers, fn(IncentiveResolver $resolver) => [
                'id' => $resolver::getId(), 'name' => $resolver->getName()
            ])
        ]);

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    protected function getEndpointTail(): string
    {
        return '/incentive-types';
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Program::class)
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}