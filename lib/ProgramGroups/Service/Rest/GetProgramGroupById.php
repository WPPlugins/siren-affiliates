<?php

namespace Siren\ProgramGroups\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Middlewares\FieldResolverMiddleware;
use Siren\Vendor\PHPNomad\Framework\Traits\CanGetResolvedFields;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\ProgramGroups\Core\Datastores\ProgramGroup\Interfaces\ProgramGroupDatastore;
use Siren\ProgramGroups\Core\Events\ProgramGroupResolverRegistryInitiated;
use Siren\ProgramGroups\Core\Models\ProgramGroup;
use Siren\ProgramGroups\Service\Providers\ProgramGroupsServiceConfigurationProvider;
use Siren\ProgramGroups\Service\Registries\ProgramGroupFieldResolverRegistry;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for retrieving a single program group by ID with field selection.
 *
 * Endpoint: GET /program-groups/{id}
 *
 * Query parameters:
 * - fields: Comma-separated list of fields to include in response.
 *   If omitted, returns default core fields.
 *
 * Available fields (registered via field resolvers):
 * - Core: id, name, description, sorter
 * - Extended: programIds, programs
 *
 * Examples:
 * - GET /program-groups/1 (returns default fields)
 * - GET /program-groups/1?fields=id,name,sorter
 * - GET /program-groups/1?fields=id,name,programIds
 * - GET /program-groups/1?fields=id,name,programs
 *
 * @see \Siren\ProgramGroups\Service\Rest\GetProgramGroups For listing program groups
 * @see \Siren\ProgramGroups\Core\Listeners\RegisterCoreProgramGroupResolvers Core field resolvers
 * @see \Siren\ProgramGroups\Service\Listeners\RegisterExtendedProgramGroupResolvers Extended field resolvers
 */
class GetProgramGroupById implements Controller, HasMiddleware, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use CanGetResolvedFields;

    /**
     * Default fields returned when no ?fields= parameter is provided.
     */
    protected const DEFAULT_FIELDS = [
        'id',
        'name',
        'description',
        'sorter',
    ];

    protected ProgramGroupsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ProgramGroupDatastore $datastore;
    protected EventStrategy $event;
    protected Response $response;
    protected LoggerStrategy $logger;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                                  $response,
        ProgramGroupsServiceConfigurationProvider $config,
        ProgramGroupDatastore                     $datastore,
        ProgramGroupFieldResolverRegistry         $fieldResolverRegistry,
        LoggerStrategy                            $logger,
        EventStrategy                             $event,
        AuthPolicyEvaluatorService                $authPolicyEvaluatorService,
        CurrentContextResolverStrategy            $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->config = $config;
        $this->datastore = $datastore;
        $this->fieldResolverRegistry = $fieldResolverRegistry;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Retrieves a program group by ID with selected fields.
     *
     * Uses the field resolver pattern to resolve requested fields. If no fields
     * parameter is provided, returns default core fields.
     *
     * @param Request $request The HTTP request containing 'id' and optional 'fields' parameters
     * @return Response Response with resolved program group data
     */
    public function getResponse(Request $request): Response
    {
        try {
            /** @var ProgramGroup $programGroup */
            $programGroup = $this->datastore->find($request->getParam('id'));

            // Get requested fields or use defaults
            $fieldsParam = $request->getParam('fields');
            $fields = $fieldsParam
                ? (is_array($fieldsParam) ? $fieldsParam : explode(',', $fieldsParam))
                : self::DEFAULT_FIELDS;

            // Use field resolver pattern (same as list endpoint)
            $result = $this->getResolvedFields($fields, [$programGroup])[0];

            $this->response->setJson($result)->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setStatus(404);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong fetching data from the database.', 500);
        }

        return $this->response;
    }

    /**
     * @inheritDoc
     */
    public function getMethod(): string
    {
        return Method::Get;
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/{id}';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        // Broadcast event to register field resolvers
        $this->event->broadcast(new ProgramGroupResolverRegistryInitiated($this->fieldResolverRegistry));

        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, ProgramGroup::class),
            new FieldResolverMiddleware($this->fieldResolverRegistry),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
