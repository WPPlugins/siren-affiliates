<?php

namespace Siren\Programs\Rest\Service;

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
use Siren\Vendor\PHPNomad\Rest\Interceptors\EventInterceptor;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Fields\Service\Interceptors\JsonFieldRenderInterceptor;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Events\ProgramResolverRegistryInitiated;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Rest\Service\Providers\ProgramsServiceConfigurationProvider;
use Siren\Programs\Service\Registries\ProgramFieldResolverRegistry;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for retrieving a single program by ID with field selection.
 *
 * Endpoint: GET /programs/{id}
 *
 * Query parameters:
 * - fields: Comma-separated list of fields to include in response.
 *   If omitted, returns default core fields.
 *
 * Available fields (registered via field resolvers):
 * - Core: id, name, description, status, units, incentiveType, incentiveResolverType, createdDate, modifiedDate
 * - Extended: engagementTypes, transactionCompilers, incentiveConfig, collaborators, collaboratorCount
 *
 * Examples:
 * - GET /programs/1 (returns default fields)
 * - GET /programs/1?fields=id,name,status
 * - GET /programs/1?fields=id,name,engagementTypes,transactionCompilers
 *
 * @see \Siren\Programs\Rest\Service\GetPrograms For listing programs
 * @see \Siren\Programs\Core\Listeners\RegisterCoreProgramResolvers Core field resolvers
 * @see \Siren\Programs\Service\Listeners\RegisterExtendedProgramResolvers Extended field resolvers
 */
class GetProgramById implements Controller, HasMiddleware, HasInterceptors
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
        'status',
        'units',
        'incentiveType',
        'incentiveResolverType',
        'createdDate',
        'modifiedDate',
    ];

    protected ProgramsServiceConfigurationProvider $endpointBaseConfigProvider;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ProgramDatastore $datastore;
    protected EventStrategy $event;
    protected Response $response;
    protected LoggerStrategy $logger;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;
    protected JsonFieldRenderInterceptor $jsonFieldRenderInterceptor;

    public function __construct(
        Response                             $response,
        ProgramsServiceConfigurationProvider $config,
        ProgramDatastore                     $programDatastore,
        LoggerStrategy                       $logger,
        ProgramFieldResolverRegistry         $fieldResolverRegistry,
        EventStrategy                        $event,
        AuthPolicyEvaluatorService           $authPolicyEvaluatorService,
        CurrentContextResolverStrategy       $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        JsonFieldRenderInterceptor $jsonFieldRenderInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->datastore = $programDatastore;
        $this->logger = $logger;
        $this->fieldResolverRegistry = $fieldResolverRegistry;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
        $this->jsonFieldRenderInterceptor = $jsonFieldRenderInterceptor;
    }

    /**
     * Retrieves a program by ID with selected fields.
     *
     * Uses the field resolver pattern to resolve requested fields. If no fields
     * parameter is provided, returns default core fields.
     *
     * @param Request $request The HTTP request containing 'id' and optional 'fields' parameters
     * @return Response Response with resolved program data
     */
    public function getResponse(Request $request): Response
    {
        try {
            /** @var Program $program */
            $program = $this->datastore->find($request->getParam('id'));

            // Get requested fields or use defaults
            $fieldsParam = $request->getParam('fields');
            $fields = $fieldsParam
                ? (is_array($fieldsParam) ? $fieldsParam : explode(',', $fieldsParam))
                : self::DEFAULT_FIELDS;

            // Use field resolver pattern (same as list endpoint)
            $result = $this->getResolvedFields($fields, [$program])[0];

            $this->response->setJson($result)->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setError('No record found with that ID.', 404);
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
        return $this->endpointBaseConfigProvider->getEndpointBase() . '/{id}';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        // Broadcast event to register field resolvers
        $this->event->broadcast(new ProgramResolverRegistryInitiated($this->fieldResolverRegistry));

        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Program::class),
            new FieldResolverMiddleware($this->fieldResolverRegistry),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new EventInterceptor(fn() => new ProgramActionEvent(ActionTypes::Read, $request, $response), $this->event),
            $this->jsonFieldRenderInterceptor,
            $this->responseNormalizerInterceptor,
            $this->opportunityIdResponseInterceptor,
        ];
    }
}
