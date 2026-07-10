<?php

namespace Siren\Opportunities\Service\Rest;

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
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Fields\Service\Interceptors\JsonFieldRenderInterceptor;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Events\OpportunityResolverRegistryInitiated;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;
use Siren\Opportunities\Service\Providers\OpportunitiesServiceConfigurationProvider;
use Siren\Opportunities\Service\Registries\OpportunityFieldResolverRegistry;
use Siren\Opportunities\Service\Rest\Events\OpportunityActionEvent;

/**
 * GET endpoint for retrieving a single opportunity by ID with field selection.
 *
 * Endpoint: GET /opportunities/{id}
 *
 * Query parameters:
 * - fields: Comma-separated list of fields to include in response. If omitted, returns default
 *   core fields.
 *
 * Available fields (registered via field resolvers):
 * - Core: id, status, lastTriggered, createdDate, modifiedDate
 * - Plus: customerCollaborators
 *
 * @see \Siren\Opportunities\Core\Listeners\RegisterCoreOpportunityResolvers
 * @see \Siren\Plus\Core\Opportunities\Listeners\RegisterPlusOpportunityResolvers
 */
class GetOpportunityById implements Controller, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;
    use CanGetResolvedFields;

    /**
     * Default fields returned when no ?fields= parameter is provided.
     */
    protected const DEFAULT_FIELDS = [
        'id',
        'status',
        'lastTriggered',
        'createdDate',
        'modifiedDate',
    ];

    protected CurrentContextResolverStrategy $currentContextResolver;
    protected OpportunityDatastore $datastore;
    protected EventStrategy $event;
    protected Response $response;
    protected LoggerStrategy $logger;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;
    protected JsonFieldRenderInterceptor $jsonFieldRenderInterceptor;

    public function __construct(
        Response                              $response,
        OpportunitiesServiceConfigurationProvider $config,
        OpportunityDatastore                  $datastore,
        LoggerStrategy                        $logger,
        OpportunityFieldResolverRegistry      $fieldResolverRegistry,
        EventStrategy                         $event,
        AuthPolicyEvaluatorService            $authPolicyEvaluatorService,
        CurrentContextResolverStrategy        $currentContextResolverStrategy,
        ResponseNormalizerInterceptor         $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor      $opportunityIdResponseInterceptor,
        JsonFieldRenderInterceptor            $jsonFieldRenderInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->datastore = $datastore;
        $this->logger = $logger;
        $this->fieldResolverRegistry = $fieldResolverRegistry;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
        $this->jsonFieldRenderInterceptor = $jsonFieldRenderInterceptor;
    }

    public function getResponse(Request $request): Response
    {
        try {
            /** @var Opportunity $opportunity */
            $opportunity = $this->datastore->find($request->getParam('id'));

            $fieldsParam = $request->getParam('fields');
            $fields = $fieldsParam
                ? (is_array($fieldsParam) ? $fieldsParam : explode(',', $fieldsParam))
                : self::DEFAULT_FIELDS;

            $result = $this->getResolvedFields($fields, [$opportunity])[0];

            $this->response->setJson($result)->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setError('No record found with that ID.', 404);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong fetching data from the database.', 500);
        }

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    protected function getEndpointTail(): string
    {
        return '/{id}';
    }

    public function getMiddleware(Request $request): array
    {
        $this->event->broadcast(new OpportunityResolverRegistryInitiated($this->fieldResolverRegistry));

        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Opportunity::class),
            new FieldResolverMiddleware($this->fieldResolverRegistry),
        ];
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new EventInterceptor(fn() => new OpportunityActionEvent(ActionTypes::Read, $request, $response), $this->event),
            $this->jsonFieldRenderInterceptor,
            $this->responseNormalizerInterceptor,
            $this->opportunityIdResponseInterceptor,
        ];
    }
}
