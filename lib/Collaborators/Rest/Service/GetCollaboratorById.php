<?php

namespace Siren\Collaborators\Rest\Service;

use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Middlewares\FieldResolverMiddleware;
use Siren\Vendor\PHPNomad\Framework\Traits\CanGetResolvedFields;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Service\Providers\CollaboratorsServiceConfigurationProvider;
use Siren\Collaborators\Service\Registries\CollaboratorFieldResolverRegistry;
use Siren\Core\Service\Middlewares\OwnerBoundAccessMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for retrieving a single collaborator by ID with field selection.
 *
 * Endpoint: GET /collaborators/{id}
 *
 * Query parameters:
 * - fields: (optional) Comma-separated list of fields to include.
 *           Defaults to core fields if not specified.
 *
 * Examples:
 * - GET /collaborators/123 → Returns collaborator with default fields
 * - GET /collaborators/123?fields=id,fullName,programs → Returns only specified fields
 * - GET /collaborators/123?fields=id,fields → Returns the id and the custom fields, as
 *   an object of key and value
 */
class GetCollaboratorById implements Controller, HasMiddleware, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;
    use CanGetResolvedFields;

    /**
     * Default fields returned when no fields parameter is provided.
     */
    protected const DEFAULT_FIELDS = [
        'id',
        'status',
        'fullName',
        'nickname',
        'email',
        'referralCode',
        'programs',
        'distributors',
        'createdDate',
        'modifiedDate',
        // The custom fields the merchant keeps about them, by key. Null for
        // a session bound to one collaborator.
        'fields',
    ];

    protected CollaboratorDatastore $datastore;
    protected Response $response;
    protected LoggerStrategy $logger;
    protected EventStrategy $event;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                                  $response,
        CollaboratorsServiceConfigurationProvider $config,
        CollaboratorDatastore                     $datastore,
        LoggerStrategy                            $logger,
        CollaboratorFieldResolverRegistry         $fieldResolverRegistry,
        EventStrategy                             $event,
        AuthPolicyEvaluatorService                $authPolicyEvaluatorService,
        CurrentContextResolverStrategy            $contextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $contextResolverStrategy;
        $this->endpointBaseConfigProvider = $config;
        $this->datastore = $datastore;
        $this->response = $response;
        $this->logger = $logger;
        $this->fieldResolverRegistry = $fieldResolverRegistry;
        $this->event = $event;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * The default fields this edition can resolve. `distributors` is resolved
     * only where the Distributions domain ships, so Lite leaves it out.
     *
     * @return string[]
     */
    protected function defaultFields(): array
    {
        return array_values(array_intersect(self::DEFAULT_FIELDS, $this->fieldResolverRegistry->getKeys()));
    }

    /**
     * Retrieves a single collaborator by ID with resolved fields.
     *
     * @param Request $request The HTTP request containing 'id' and optional 'fields'
     * @return Response Response with status 200 and JSON collaborator data, 404 if not found, or 500 on error
     */
    public function getResponse(Request $request): Response
    {
        try {
            $collaborator = $this->datastore->find($request->getParam('id'));

            $fieldsParam = $request->getParam('fields');
            $fields = $fieldsParam
                ? (is_array($fieldsParam) ? $fieldsParam : explode(',', $fieldsParam))
                : $this->defaultFields();

            $result = $this->getResolvedFields($fields, [$collaborator])[0];

            $this->response->setJson($result)->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setStatus(404);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong fetching data from the database.', 500);
        }

        return $this->response;
    }

    /** @inheritDoc */
    public function getMethod(): string
    {
        return Method::Get;
    }

    /** @inheritDoc */
    protected function getEndpointTail(): string
    {
        return '/{id}';
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        $this->event->broadcast(new CollaboratorResolverRegistryInitiated($this->fieldResolverRegistry));

        return [
            // Org-wide sessions pass. A collaborator passes only for their own id,
            // and gets 404 for anyone else's.
            new OwnerBoundAccessMiddleware($this->datastore, 'id'),
            new FieldResolverMiddleware($this->fieldResolverRegistry)
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}