<?php

namespace Siren\Conversions\Rest\Service;

use Siren\Conversions\Rest\Service\Middlewares\NoTestSalesFilterMiddleware;
use Siren\Core\Service\Middlewares\DayRangeFilterMiddleware;
use Siren\Core\Interfaces\ListTimeZone;
use Siren\Core\Service\Services\UtcListTimeZone;
use Siren\Core\Service\Middlewares\PageSizeMiddleware;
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
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Events\ConversionResolverRegistryInitiated;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Conversions\Core\Services\ConversionLookupService;
use Siren\Conversions\Rest\Service\Providers\ConversionsServiceConfigurationProvider;
use Siren\Conversions\Service\Registries\ConversionFieldResolverRegistry;
use Siren\Core\Service\Interceptors\ListResponseWrapperInterceptor;
use Siren\Core\Service\Middlewares\FilterMiddleware;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for retrieving a list of conversions with filtering, pagination, and field selection.
 *
 * Endpoint: GET /conversions
 *
 * Query parameters:
 * - fields: Comma-separated list of fields to include (default: core fields)
 * - status: Filter by conversion status
 * - engagementId: Filter by engagement ID
 * - collaboratorId: Filter by the collaborator who earned the conversion. Not a column on the
 *                   conversions table: resolved through the engagement by {@see ConversionLookupService}.
 * - programId: Filter by the program the conversion was earned in. Resolved the same way.
 * - type: Filter by conversion type
 * - obligationId: Filter by obligation ID
 * - transactionId: Filter by transaction ID
 * - number: Results per page (default 10)
 * - offset: Pagination offset (default 0)
 * - orderBy: Sort field (default 'id')
 * - order: Sort direction (default 'DESC')
 *
 * Available fields (registered via field resolvers):
 * - Core: id, engagementId, transactionId, obligationId, status, type, dateCreated, dateModified
 * - Extended: engagementScore, programId, collaboratorId
 *
 * Examples:
 * - GET /conversions?fields=id,status,type
 * - GET /conversions?fields=id,status,engagementScore,programId&status=approved
 */
class GetConversions implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use CanGetResolvedFields;

    /**
     * Default fields returned when no ?fields= parameter is provided.
     */
    protected const DEFAULT_FIELDS = [
        'id',
        'engagementId',
        'transactionId',
        'obligationId',
        // Resolved display fields the shared conversion tables render. The
        // frontend list call sends no ?fields=, so without these the embedded
        // conversion tables showed "—" for both collaborator and amount.
        'collaboratorName',
        'amount',
        // The currency `amount` is in. Without it a table can only guess.
        'obligationAwardType',
        // Whether the conversion came from a test sale, which the tables mark.
        'isTest',
        'status',
        'type',
        'dateCreated',
        'dateModified',
    ];

    protected const FILTERABLE_COLUMNS = ['status', 'engagementId', 'type', 'obligationId', 'transactionId'];
    protected const SEARCHABLE_COLUMNS = [];

    protected ConversionsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ConversionDatastore $datastore;
    protected EventStrategy $event;
    protected Response $response;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;
    protected ConversionLookupService $lookupService;

    public function __construct(
        EventStrategy                            $event,
        ConversionsServiceConfigurationProvider  $config,
        Response                                 $response,
        ConversionDatastore                      $datastore,
        ConversionFieldResolverRegistry          $fieldResolverRegistry,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ConversionLookupService $lookupService,
        protected ?ListTimeZone $listTimeZone = null,
        protected ?NoTestSalesFilterMiddleware $noTestSales = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->config = $config;
        $this->datastore = $datastore;
        $this->fieldResolverRegistry = $fieldResolverRegistry;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
        $this->lookupService = $lookupService;
    }

    /**
     * Retrieves a paginated list of conversions with resolved fields.
     *
     * @param Request $request The HTTP request containing filter, pagination, and field parameters
     * @return Response Response with list of conversions or error
     */
    public function getResponse(Request $request): Response
    {
        try {
            $filters = $request->getParam('_filters') ?? [];
            $number = $request->getParam('number') ?? 10;
            $offset = $request->getParam('offset') ?? 0;
            $orderBy = $request->getParam('orderBy') ?? 'id';
            $order = $request->getParam('order') ?? 'DESC';

            // `collaboratorId` and `programId` are not columns on the conversions table. They
            // live on the engagement each conversion points at. The lookup service resolves the
            // matching engagement ids, which we AND into the WHERE clause so the column filters
            // (status, type, transactionId) compose normally.
            //
            // No matching engagement means no matching conversion. Answer with an empty page
            // straight away, because an empty IN (...) is invalid SQL.
            $collaboratorId = $this->getIdParam($request, 'collaboratorId');
            $programId = $this->getIdParam($request, 'programId');

            if ($collaboratorId !== null || $programId !== null) {
                $engagementIds = $this->lookupService->findEngagementIds($collaboratorId, $programId);

                if (empty($engagementIds)) {
                    $this->response->setHeader('x-siren-estimated-count', '0');
                    $this->response->setHeader('Access-Control-Expose-Headers', 'x-siren-estimated-count');
                    $this->response->setJson([])->setStatus(200);
                    return $this->response;
                }

                // The datastore reads groups of clauses. A bare clause appended here is
                // dropped without an error, so the filter must be its own AND group.
                $filters[] = [
                    'type' => 'AND',
                    'clauses' => [['column' => 'engagementId', 'operator' => 'IN', 'value' => $engagementIds]],
                ];
            }

            /** @var Conversion[] $conversions */
            $conversions = $this->datastore->where($filters, $number, $offset, $orderBy, $order);
            $count = $filters === [] ? $this->datastore->getEstimatedCount() : $this->datastore->countWhere($filters);

            // Get requested fields or use defaults
            // Support both 'fields' parameter and legacy 'include=extended'
            $fieldsParam = $request->getParam('fields');
            $include = $request->getParam('include') ?? '';

            if ($fieldsParam) {
                $fields = is_array($fieldsParam) ? $fieldsParam : explode(',', $fieldsParam);
            } elseif (str_contains($include, 'extended')) {
                // Legacy support: include=extended returns default fields plus extended
                $fields = array_merge(self::DEFAULT_FIELDS, ['engagementScore', 'programId', 'collaboratorId']);
            } else {
                $fields = self::DEFAULT_FIELDS;
            }

            // Use field resolver pattern
            $results = $this->getResolvedFields($fields, $conversions);

            $this->response->setHeader('x-siren-estimated-count', $count);
            $this->response->setHeader('Access-Control-Expose-Headers', 'x-siren-estimated-count');
            $this->response->setJson($results)->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setJson([])->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->response->setError('Something went wrong when fetching conversion data', 500);
        }

        return $this->response;
    }

    /**
     * Reads an id filter from the request. Returns null when the filter is absent or blank,
     * so an empty `?collaboratorId=` behaves like no filter at all.
     *
     * @param Request $request
     * @param string $name
     * @return int|null
     */
    protected function getIdParam(Request $request, string $name): ?int
    {
        if (!$request->hasParam($name)) {
            return null;
        }

        $value = $request->getParam($name);

        return $value === null || $value === '' ? null : (int) $value;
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
        return $this->config->getEndpointBase();
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        // Broadcast event to register field resolvers
        $this->event->broadcast(new ConversionResolverRegistryInitiated($this->fieldResolverRegistry));

        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Conversion::class),
            new FilterMiddleware(static::FILTERABLE_COLUMNS, static::SEARCHABLE_COLUMNS),
            new ValidationMiddleware($this),
            new DayRangeFilterMiddleware($this->listTimeZone ?? new UtcListTimeZone()),
            ...($this->noTestSales === null ? [] : [$this->noTestSales]),
            new FieldResolverMiddleware($this->fieldResolverRegistry),
            new PageSizeMiddleware(),
        ];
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

    /**
     * Returns validation rules for the GetConversions endpoint.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            'orderBy' => (new ValidationSet())->addValidation(fn() => new IsAny(['id', 'engagementId', 'type', 'status', 'dateCreated'])),
            'offset' => (new ValidationSet())->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'collaboratorId' => (new ValidationSet())->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'programId' => (new ValidationSet())->addValidation(fn() => new IsType(BasicTypes::Integer)),
        ];
    }
}
