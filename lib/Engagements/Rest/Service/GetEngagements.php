<?php

namespace Siren\Engagements\Rest\Service;

use Siren\Core\Service\Middlewares\DayRangeFilterMiddleware;
use Siren\Core\Interfaces\ListTimeZone;
use Siren\Core\Service\Services\UtcListTimeZone;
use Siren\Validations\Core\IsOneOf;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Middlewares\FieldResolverMiddleware;
use Siren\Core\Service\Middlewares\PageSizeMiddleware;
use Siren\Vendor\PHPNomad\Framework\Traits\CanGetResolvedFields;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Vendor\PHPNomad\Rest\Validations\IsGreaterThan;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Service\Middlewares\CollaboratorAliasResolverMiddleware;
use Siren\Engagements\Core\Interfaces\CouponCodeHolder;
use Siren\Core\Service\Interceptors\ListResponseWrapperInterceptor;
use Siren\Core\Service\Middlewares\AutoFilterByOwnerMiddleware;
use Siren\Core\Service\Middlewares\FilterMiddleware;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Events\EngagementResolverRegistryInitiated;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Engagements\Service\Providers\EngagementsServiceConfigurationProvider;
use Siren\Engagements\Service\Registries\EngagementFieldResolverRegistry;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for listing engagements with filtering, pagination, and field selection.
 *
 * Endpoint: GET /engagements
 *
 * Query parameters:
 * - status: Filter by status (active, complete, expired)
 * - collaboratorId: Filter by collaborator
 * - programId: Filter by program
 * - number: Page size (default 10)
 * - offset: Starting position (default 0)
 * - orderBy: Sort column (default 'id')
 * - order: Sort direction ASC/DESC (default 'DESC')
 * - fields: Comma-separated list of fields to include in response
 *
 * Available fields (registered via field resolvers):
 * - Core: id, opportunityId, programId, collaboratorId, score, status, dateCreated, dateModified
 * - Extended: collaboratorName, programName
 *
 * Examples:
 * - GET /engagements
 * - GET /engagements?status=active
 * - GET /engagements?fields=id,status,collaboratorName,programName
 */
class GetEngagements implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    /**
     * Columns the list can be sorted by: the stored columns of the table.
     */
    public const SORTABLE_COLUMNS = ['id', 'opportunityId', 'programId', 'collaboratorId', 'score', 'status', 'source', 'dateCreated', 'dateModified'];

    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;
    use CanGetResolvedFields;

    /**
     * Columns that can be filtered with exact match.
     */
    protected const FILTERABLE_COLUMNS = ['status', 'collaboratorId', 'programId', 'opportunityId'];

    /**
     * Columns searched with LIKE when ?s= is provided.
     */
    protected const SEARCHABLE_COLUMNS = [];

    /**
     * Default fields returned when no ?fields= parameter is provided.
     */
    protected const DEFAULT_FIELDS = [
        'id',
        'opportunityId',
        'programId',
        'collaboratorId',
        // Resolved display fields the shared engagements table renders. Without
        // these in the default set, every row fell back to "Collaborator #460" /
        // "Program #299" because the frontend list call sends no ?fields=.
        'collaboratorName',
        'programName',
        'score',
        'status',
        'dateCreated',
        'dateModified',
    ];

    protected CurrentContextResolverStrategy $currentContextResolver;
    protected EventStrategy $event;
    protected EngagementDatastore $datastore;
    protected CollaboratorDatastore $collaboratorDatastore;
    protected CollaboratorAliasesDatastore $aliasDatastore;
    protected ?CouponCodeHolder $couponHolders;
    protected Response $response;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        EventStrategy                           $event,
        EngagementsServiceConfigurationProvider $config,
        Response                                $response,
        EngagementDatastore                     $datastore,
        EngagementFieldResolverRegistry         $fieldResolverRegistry,
        AuthPolicyEvaluatorService              $authPolicyEvaluatorService,
        CurrentContextResolverStrategy          $currentContextResolverStrategy,
        CollaboratorDatastore                   $collaboratorDatastore,
        CollaboratorAliasesDatastore            $aliasDatastore,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ?CouponCodeHolder $couponHolders = null,
        protected ?ListTimeZone $listTimeZone = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->datastore = $datastore;
        $this->fieldResolverRegistry = $fieldResolverRegistry;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->aliasDatastore = $aliasDatastore;
        $this->couponHolders = $couponHolders;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Retrieves a filtered, paginated list of engagements with selected fields.
     *
     * @param Request $request The HTTP request with filters, pagination, and fields
     * @return Response Response with status 200 and JSON array of engagements
     */
    public function getResponse(Request $request): Response
    {
        try {
            $filters = $request->getParam('_filters') ?? [];

            $engagements = $this->datastore->where(
                $filters,
                $request->getParam('number') ?? 10,
                $request->getParam('offset') ?? 0,
                $request->getParam('orderBy') ?? 'id',
                $request->getParam('order') ?? 'DESC'
            );

            // Get requested fields or use defaults
            // Support both 'fields' parameter and legacy 'include=extended'
            $fieldsParam = $request->getParam('fields');
            $include = $request->getParam('include') ?? '';

            if ($fieldsParam) {
                $fields = is_array($fieldsParam) ? $fieldsParam : explode(',', $fieldsParam);
            } elseif (str_contains($include, 'extended')) {
                // Legacy support: include=extended returns all fields
                $fields = array_merge(self::DEFAULT_FIELDS, ['collaboratorName', 'programName']);
            } else {
                $fields = self::DEFAULT_FIELDS;
            }

            // Use field resolver pattern
            $result = $this->getResolvedFields($fields, $engagements);

            // The total must reflect the FILTERED set: pagination depends on
            // it, and owner-scoped callers must never read org-wide counts.
            $this->response->setHeader(
                'x-siren-estimated-count',
                $filters === [] ? $this->datastore->getEstimatedCount() : $this->datastore->countWhere($filters)
            );
            $this->response->setHeader('Access-Control-Expose-Headers', 'x-siren-estimated-count');

            $this->response->setJson($result)->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setJson([])->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->response->setError('Something went wrong when fetching engagement data', 500);
        }

        return $this->response;
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        // Broadcast event to register field resolvers
        $this->event->broadcast(new EngagementResolverRegistryInitiated($this->fieldResolverRegistry));

        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Engagement::class),
            // AutoFilterByOwnerMiddleware ensures collaborators only see their own engagements.
            // Admin users bypass this filter and can see all records.
            new AutoFilterByOwnerMiddleware($this->collaboratorDatastore, 'collaboratorId', Engagement::class),
            // Resolve collaborator aliases before validation and filtering
            new CollaboratorAliasResolverMiddleware($this->aliasDatastore, couponHolders: $this->couponHolders),
            new ValidationMiddleware($this),
            new FilterMiddleware(self::FILTERABLE_COLUMNS, self::SEARCHABLE_COLUMNS),
            new DayRangeFilterMiddleware($this->listTimeZone ?? new UtcListTimeZone()),
            new PageSizeMiddleware(),
            new FieldResolverMiddleware($this->fieldResolverRegistry),
        ];
    }

    /**
     * Returns validation rules for the GetEngagements endpoint request parameters.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            // Only stored columns can be sorted on. A count shown beside a
            // record, such as unpaid obligations, is worked out per row after
            // the query, so asking to sort by it used to reach the database as
            // an unknown column and return 500.
            'orderBy' => (new ValidationSet())
                ->addValidation(fn() => new IsOneOf(self::SORTABLE_COLUMNS)),
            'order' => (new ValidationSet())
                ->addValidation(fn() => new IsOneOf(['ASC', 'DESC', 'asc', 'desc'])),
            'offset' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Integer))
                ->addValidation(fn() => new IsGreaterThan(-1))
        ];
    }

    protected function getEndpointTail(): string
    {
        return '';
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
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new ListResponseWrapperInterceptor(), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor,
        ];
    }
}
