<?php

namespace Siren\Collaborators\Service\Rest;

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
use Siren\Collaborators\Core\Services\GroupSorterStorageService;
use Siren\Collaborators\Service\Providers\CollaboratorsServiceConfigurationProvider;
use Siren\Core\Service\Interceptors\RegistryResponseInterceptor;
use Siren\Core\Service\Interfaces\RegistryController;
use Siren\ProgramGroups\Core\Models\ProgramGroup;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for retrieving available program group sorters.
 *
 * Endpoint: GET /collaborators/group-sorters
 *
 * Returns the list of registered program sorter strategies that determine
 * which program wins when multiple programs in a group could trigger.
 * Each option includes:
 * - id: The unique identifier for the sorter strategy
 * - name: Human-readable name for display
 *
 * Example response:
 * {
 *   "options": [
 *     { "id": "oldestBindingWins", "name": "Oldest Binding Wins" },
 *     { "id": "newestBindingWins", "name": "Newest Binding Wins" },
 *     ...
 *   ]
 * }
 *
 * @see \Siren\ProgramGroups\Core\Interfaces\ProgramSorterStrategy
 */
class GetGroupSorters implements RegistryController, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected Response $response;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected GroupSorterStorageService $sorterStorage;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        Response $response,
        CollaboratorsServiceConfigurationProvider $config,
        CurrentContextResolverStrategy $contextResolverStrategy,
        GroupSorterStorageService $sorterStorage,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $contextResolverStrategy;
        $this->sorterStorage = $sorterStorage;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Retrieves all registered program group sorters.
     *
     * @param Request $request The HTTP request
     * @return Response Response containing group sorters (transformed by interceptor)
     */
    public function getResponse(Request $request): Response
    {
        $this->response->setJson($this->sorterStorage->getSorters())->setStatus(200);

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    protected function getEndpointTail(): string
    {
        return '/group-sorters';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, ProgramGroup::class)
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
