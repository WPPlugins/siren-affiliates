<?php

namespace Siren\Opportunities\Service\Rest;

use Siren\Validations\Core\IsOneOf;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Middlewares\FieldResolverMiddleware;
use Siren\Core\Service\Middlewares\PageSizeMiddleware;
use Siren\Vendor\PHPNomad\Framework\Traits\CanGetResolvedFields;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interceptors\EventInterceptor;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsGreaterThan;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Core\Service\Interceptors\ListResponseWrapperInterceptor;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Core\Service\Middlewares\DefaultFieldsMiddleware;
use Siren\Core\Service\Middlewares\FilterMiddleware;
use Siren\Fields\Service\Interceptors\JsonFieldRenderInterceptor;
use Siren\Mappings\Core\Datastores\Mapping\Interfaces\MappingDatastore;
use Siren\Mappings\Core\Models\Mapping;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore;
use Siren\Opportunities\Core\Events\OpportunityResolverRegistryInitiated;
use Siren\Opportunities\Core\Models\Opportunity;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;
use Siren\Opportunities\Service\Providers\OpportunitiesServiceConfigurationProvider;
use Siren\Opportunities\Service\Registries\OpportunityFieldResolverRegistry;
use Siren\Opportunities\Service\Rest\Events\OpportunityActionEvent;

/**
 * GET endpoint for listing opportunities with filtering, pagination, and field selection.
 *
 * Endpoint: GET /opportunities
 *
 * Query parameters:
 * - fields: Comma-separated list of fields to include. Defaults to id, status, lastTriggered, createdDate, modifiedDate
 * - status: Filter by status — values defined by the Opportunity model (`active`, `inactive`,
 *   `invalid`; extended statuses may be introduced by future domain rules)
 * - number: Page size (default 10)
 * - offset: Starting position (default 0)
 * - orderBy: Sort column (default 'id')
 * - order: Sort direction ASC/DESC (default 'ASC')
 */
class GetOpportunities implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    /**
     * Columns the list can be sorted by: the stored columns of the table.
     */
    public const SORTABLE_COLUMNS = ['id', 'status', 'lastTriggered', 'dateCreated', 'dateModified'];

    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;
    use CanGetResolvedFields;

    protected const FILTERABLE_COLUMNS = ['status'];
    protected const SEARCHABLE_COLUMNS = [];

    /**
     * Fields returned when the request sends no ?fields= parameter. They are
     * read straight off the record, so the default list costs no extra lookups.
     */
    protected const DEFAULT_FIELDS = ['id', 'status', 'lastTriggered', 'createdDate', 'modifiedDate'];

    /**
     * Mapping externalType written by the customer-ownership binding
     * (localType=opportunity, externalType=collaborator). Lets `?collaboratorId=` list the
     * customers a collaborator owns. Kept as a local literal so this core controller stays
     * independent of the Plus-tier binding classes.
     */
    protected const COLLABORATOR_EXTERNAL_TYPE = 'collaborator';

    protected CurrentContextResolverStrategy $currentContextResolver;
    protected EventStrategy $event;
    protected OpportunityDatastore $datastore;
    protected MappingDatastore $mappings;
    protected Response $response;
    protected LoggerStrategy $logger;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;
    protected JsonFieldRenderInterceptor $jsonFieldRenderInterceptor;

    public function __construct(
        EventStrategy                             $event,
        OpportunitiesServiceConfigurationProvider $config,
        Response                                  $response,
        OpportunityDatastore                      $datastore,
        MappingDatastore                          $mappings,
        LoggerStrategy                            $logger,
        OpportunityFieldResolverRegistry          $fieldResolverRegistry,
        AuthPolicyEvaluatorService                $authPolicyEvaluatorService,
        CurrentContextResolverStrategy            $currentContextResolverStrategy,
        ResponseNormalizerInterceptor             $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor          $opportunityIdResponseInterceptor,
        JsonFieldRenderInterceptor                $jsonFieldRenderInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->fieldResolverRegistry = $fieldResolverRegistry;
        $this->event = $event;
        $this->response = $response;
        $this->datastore = $datastore;
        $this->mappings = $mappings;
        $this->logger = $logger;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
        $this->jsonFieldRenderInterceptor = $jsonFieldRenderInterceptor;
    }

    public function getResponse(Request $request): Response
    {
        try {
            $filters = $request->getParam('_filters') ?? [];

            // `?collaboratorId=` lists the customers (opportunities) a collaborator owns. Resolved
            // through the mappings table and added as its own AND group (the datastore's `where()`
            // takes grouped conditions: `[['type'=>'AND','clauses'=>[...]]]`, not flat clauses).
            // An empty owned-set forces a no-match clause so the normal response/interceptor flow
            // still runs and returns an empty list.
            $collaboratorId = $request->getParam('collaboratorId');
            if ($collaboratorId !== null) {
                $ownedIds = $this->opportunityIdsForCollaborator((int) $collaboratorId);
                $filters[] = [
                    'type' => 'AND',
                    'clauses' => [
                        ['column' => 'id', 'operator' => 'IN', 'value' => $ownedIds === [] ? [0] : $ownedIds],
                    ],
                ];
            }

            $opportunities = $this->datastore->where(
                $filters,
                $request->getParam('number') ?? 10,
                $request->getParam('offset') ?? 0,
                $request->getParam('orderBy') ?? 'id',
                $request->getParam('order') ?? 'ASC'
            );

            $fields = $request->getParam('fields');
            $result = $this->getResolvedFields($fields, $opportunities);

            $this->response->setHeader('x-siren-estimated-count', (string) ($filters === [] ? $this->datastore->getEstimatedCount() : $this->datastore->countWhere($filters)));
            $this->response->setHeader('Access-Control-Expose-Headers', 'x-siren-estimated-count');

            $this->response->setJson($result)->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong when fetching opportunity data', 500);
        }

        return $this->response;
    }

    public function getMiddleware(Request $request): array
    {
        $this->event->broadcast(new OpportunityResolverRegistryInitiated($this->fieldResolverRegistry));

        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Opportunity::class),
            // A request with no ?fields= gets the default set, not a 400.
            new DefaultFieldsMiddleware(self::DEFAULT_FIELDS),
            new ValidationMiddleware($this),
            new FilterMiddleware(self::FILTERABLE_COLUMNS, self::SEARCHABLE_COLUMNS),
            new FieldResolverMiddleware($this->fieldResolverRegistry),
            new PageSizeMiddleware(),
        ];
    }

    public function getValidations(): array
    {
        return [
            'fields' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::String)),
            // Only stored columns can be sorted on. A count shown beside a
            // record, such as pending obligations, is worked out per row after
            // the query, so asking to sort by it used to reach the database as
            // an unknown column and return 500.
            'orderBy' => (new ValidationSet())
                ->addValidation(fn() => new IsOneOf(self::SORTABLE_COLUMNS)),
            'offset' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Integer))
                ->addValidation(fn() => new IsGreaterThan(-1)),
            'number' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Integer))
                ->addValidation(fn() => new IsGreaterThan(0)),
            'order' => (new ValidationSet())
                ->addValidation(fn() => new IsAny(['ASC', 'DESC', 'asc', 'desc'])),
            'collaboratorId' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Integer))
                ->addValidation(fn() => new IsGreaterThan(0)),
        ];
    }

    /**
     * Resolve the opportunity ids a collaborator owns, via the customer-ownership mappings
     * (localType=opportunity, externalType=collaborator, externalId=collaboratorId).
     *
     * @return list<int>
     */
    protected function opportunityIdsForCollaborator(int $collaboratorId): array
    {
        if ($collaboratorId <= 0) {
            return [];
        }

        try {
            $mappings = $this->mappings->andWhere([
                ['column' => 'localType', 'operator' => '=', 'value' => Opportunity::MAPPING_LOCAL_TYPE],
                ['column' => 'externalType', 'operator' => '=', 'value' => self::COLLABORATOR_EXTERNAL_TYPE],
                ['column' => 'externalId', 'operator' => '=', 'value' => $collaboratorId],
            ]);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return [];
        }

        return array_values(array_unique(array_map(
            fn(Mapping $mapping) => (int) $mapping->getLocalId(),
            $mappings
        )));
    }

    protected function getEndpointTail(): string
    {
        return '';
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new EventInterceptor(fn() => new OpportunityActionEvent(ActionTypes::Read, $request, $response), $this->event),
            new ListResponseWrapperInterceptor(),
            $this->jsonFieldRenderInterceptor,
            $this->responseNormalizerInterceptor,
            $this->opportunityIdResponseInterceptor,
        ];
    }
}
