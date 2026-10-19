<?php

namespace Siren\Fulfillments\Rest\Service;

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
use Siren\Core\Service\Middlewares\FilterMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Core\Service\Interceptors\ListResponseWrapperInterceptor;
use Siren\Fulfillments\Core\Datastores\Fulfillment\Interfaces\FulfillmentDatastore;
use Siren\Fulfillments\Core\Events\FulfillmentResolverRegistryInitiated;
use Siren\Fulfillments\Core\Models\Fulfillment;
use Siren\Fulfillments\Rest\Service\Middlewares\PayoutStatusFilterMiddleware;
use Siren\Fulfillments\Rest\Service\Providers\FulfillmentsServiceConfigurationProvider;
use Siren\Fulfillments\Service\Registries\FulfillmentFieldResolverRegistry;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for retrieving a list of fulfillments with filtering, pagination, and field selection.
 *
 * Endpoint: GET /fulfillments
 *
 * Query parameters:
 * - status: Filter by fulfillment status
 * - payoutStatus: Only fulfillments holding at least one payout in this
 *   status (paid, unpaid, processing, failed). `payoutStatus=failed` lists the
 *   fulfillments that need attention.
 * - number: Results per page (default 10)
 * - offset: Pagination offset (default 0)
 * - orderBy: Sort field (default 'id')
 * - order: Sort direction (default 'DESC')
 * - fields: Comma-separated list of fields to include in response
 *
 * Available fields (registered via field resolvers):
 * - Core: id, status, dateCreated, dateModified
 * - Extended: payoutCount, paidCount, unpaidCount, failedCount, totalValue, currency, payouts.
 *   unpaidCount is every payout that is not paid, so it includes the failed ones.
 *
 * Examples:
 * - GET /fulfillments
 * - GET /fulfillments?status=pending
 * - GET /fulfillments?payoutStatus=failed
 * - GET /fulfillments?fields=id,status,payoutCount,totalValue
 */
class GetFulfillments implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use CanGetResolvedFields;

    protected const FILTERABLE_COLUMNS = ['status'];
    protected const SEARCHABLE_COLUMNS = [];

    /**
     * Default fields returned when no ?fields= parameter is provided.
     */
    protected const DEFAULT_FIELDS = [
        'id',
        'status',
        'dateCreated',
        'dateModified',
    ];

    protected FulfillmentsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected FulfillmentDatastore $datastore;
    protected EventStrategy $event;
    protected Response $response;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;
    protected PayoutStatusFilterMiddleware $payoutStatusFilter;

    public function __construct(
        EventStrategy                            $event,
        FulfillmentsServiceConfigurationProvider $config,
        Response                                 $response,
        FulfillmentDatastore                     $datastore,
        FulfillmentFieldResolverRegistry         $fieldResolverRegistry,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        PayoutStatusFilterMiddleware $payoutStatusFilter
    ) {
        $this->payoutStatusFilter = $payoutStatusFilter;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->config = $config;
        $this->datastore = $datastore;
        $this->fieldResolverRegistry = $fieldResolverRegistry;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Retrieves a paginated list of fulfillments with optional filtering and field selection.
     *
     * @param Request $request The HTTP request containing filter, pagination, and field parameters
     * @return Response Response with list of fulfillments or error
     */
    public function getResponse(Request $request): Response
    {
        try {
            $filters = $request->getParam('_filters') ?? [];
            $number = $request->getParam('number') ?? 10;
            $offset = $request->getParam('offset') ?? 0;
            $orderBy = $request->getParam('orderBy') ?? 'id';
            $order = $request->getParam('order') ?? 'DESC';

            /** @var Fulfillment[] $fulfillments */
            $fulfillments = $this->datastore->where($filters, $number, $offset, $orderBy, $order);
            $count = $filters === [] ? $this->datastore->getEstimatedCount() : $this->datastore->countWhere($filters);

            // Get requested fields or use defaults
            // Support both 'fields' parameter and legacy 'include=extended'
            $fieldsParam = $request->getParam('fields');
            $include = $request->getParam('include') ?? '';

            if ($fieldsParam) {
                $fields = is_array($fieldsParam) ? $fieldsParam : explode(',', $fieldsParam);
            } elseif (str_contains($include, 'extended')) {
                // Legacy support: include=extended returns all fields
                $fields = array_merge(self::DEFAULT_FIELDS, ['payoutCount', 'paidCount', 'unpaidCount', 'failedCount', 'totalValue', 'currency']);
            } else {
                $fields = self::DEFAULT_FIELDS;
            }

            // Use field resolver pattern
            $results = $this->getResolvedFields($fields, $fulfillments);

            $this->response->setHeader('x-siren-estimated-count', $count);
            $this->response->setHeader('Access-Control-Expose-Headers', 'x-siren-estimated-count');
            $this->response->setJson($results)->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setJson([])->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->response->setError('Something went wrong when fetching fulfillment data', 500);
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
        return $this->config->getEndpointBase();
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        // Broadcast event to register field resolvers
        $this->event->broadcast(new FulfillmentResolverRegistryInitiated($this->fieldResolverRegistry));

        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Fulfillment::class),
            new FilterMiddleware(static::FILTERABLE_COLUMNS, static::SEARCHABLE_COLUMNS),
            new ValidationMiddleware($this),
            // After validation, so only a known payout status reaches the query.
            $this->payoutStatusFilter,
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
     * Returns validation rules for the GetFulfillments endpoint.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            'orderBy' => (new ValidationSet())->addValidation(fn() => new IsAny(['id', 'status', 'dateCreated'])),
            'offset' => (new ValidationSet())->addValidation(fn() => new IsType(BasicTypes::Integer)),
            PayoutStatusFilterMiddleware::PARAM => (new ValidationSet())
                ->addValidation(fn() => new IsAny(PayoutStatusFilterMiddleware::STATUSES)),
        ];
    }
}
