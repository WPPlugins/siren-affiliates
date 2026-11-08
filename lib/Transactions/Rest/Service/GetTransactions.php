<?php

namespace Siren\Transactions\Rest\Service;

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
use Siren\Core\Service\Interceptors\ListResponseWrapperInterceptor;
use Siren\Core\Service\Middlewares\FilterMiddleware;
use Siren\Transactions\Core\Datastores\Transaction\Interfaces\TransactionDatastore;
use Siren\Transactions\Core\Events\TransactionResolverRegistryInitiated;
use Siren\Transactions\Core\Models\Transaction;
use Siren\Transactions\Rest\Service\Middlewares\AnalyticsLinkFilterMiddleware;
use Siren\Transactions\Rest\Service\Middlewares\CreditedFilterMiddleware;
use Siren\Transactions\Rest\Service\Middlewares\LinkedSales;
use Siren\Transactions\Rest\Service\Providers\TransactionsServiceConfigurationProvider;
use Siren\Transactions\Service\Registries\TransactionFieldResolverRegistry;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for retrieving a list of transactions with filtering, pagination, and field selection.
 *
 * Endpoint: GET /transactions
 *
 * Query parameters:
 * - fields: Comma-separated list of fields to include (default: id,status,dateCreated)
 * - status: Filter by transaction status
 * - credited: 1 for transactions a conversion credits to a collaborator, 0 for
 *   the rest (see {@see CreditedFilterMiddleware})
 * - number: Results per page (default 10)
 * - offset: Pagination offset (default 0)
 * - orderBy: Sort field (default 'id')
 * - order: Sort direction (default 'DESC')
 *
 * Available fields (registered via field resolvers):
 * - Core: id, status, dateCreated
 * - Extended: details, detailCount, totalValue, totalQuantity, currency
 *
 * Examples:
 * - GET /transactions?fields=id,status,dateCreated
 * - GET /transactions?fields=id,status,totalValue,currency&status=complete
 * - GET /transactions?fields=id,status,detailCount&include=extended (legacy support)
 */
class GetTransactions implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use CanGetResolvedFields;

    /**
     * Default fields returned when no ?fields= parameter is provided.
     */
    protected const DEFAULT_FIELDS = [
        'id',
        'status',
        'dateCreated',
    ];

    protected const FILTERABLE_COLUMNS = ['status'];
    protected const SEARCHABLE_COLUMNS = [];

    protected TransactionsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected TransactionDatastore $datastore;
    protected EventStrategy $event;
    protected Response $response;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        TransactionsServiceConfigurationProvider $config,
        Response                                 $response,
        TransactionDatastore                     $datastore,
        TransactionFieldResolverRegistry         $fieldResolverRegistry,
        EventStrategy                            $event,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        protected ConversionDatastore $conversions,
        protected ?AnalyticsLinkFilterMiddleware $analyticsLinks = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->response = $response;
        $this->config = $config;
        $this->datastore = $datastore;
        $this->fieldResolverRegistry = $fieldResolverRegistry;
        $this->event = $event;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Retrieves a paginated list of transactions with resolved fields.
     *
     * @param Request $request The HTTP request containing filter, pagination, and field parameters
     * @return Response Response with list of transactions or error
     */
    public function getResponse(Request $request): Response
    {
        try {
            $filters = $request->getParam('_filters') ?? [];
            $number = $request->getParam('number') ?? 10;
            $offset = $request->getParam('offset') ?? 0;
            $orderBy = $request->getParam('orderBy') ?? 'id';
            $order = $request->getParam('order') ?? 'DESC';

            /** @var Transaction[] $transactions */
            $transactions = $this->datastore->where($filters, $number, $offset, $orderBy, $order);
            $count = $filters === [] ? $this->datastore->getEstimatedCount() : $this->datastore->countWhere($filters);

            // Get requested fields or use defaults
            // Support both 'fields' parameter and legacy 'include=extended'
            $fieldsParam = $request->getParam('fields');
            $include = $request->getParam('include') ?? '';

            if ($fieldsParam) {
                $fields = is_array($fieldsParam) ? $fieldsParam : explode(',', $fieldsParam);
            } elseif (str_contains($include, 'extended')) {
                // Legacy support: include=extended returns default fields plus summary fields
                $fields = array_merge(self::DEFAULT_FIELDS, ['detailCount', 'totalValue', 'totalQuantity', 'currency']);
            } else {
                $fields = self::DEFAULT_FIELDS;
            }

            // Use field resolver pattern
            $results = $this->getResolvedFields($fields, $transactions);

            $this->response->setHeader('x-siren-estimated-count', $count);
            $this->response->setHeader('Access-Control-Expose-Headers', 'x-siren-estimated-count');

            if ($request->getParam(LinkedSales::CAPPED_PARAM) === true) {
                $this->response->setHeader(ListResponseWrapperInterceptor::CAPPED_HEADER, (string) LinkedSales::MAX_SALES);
            }

            $this->response->setJson($results)->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setJson([])->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->response->setError('Something went wrong when fetching transaction data', 500);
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
        $this->event->broadcast(new TransactionResolverRegistryInitiated($this->fieldResolverRegistry));

        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Transaction::class),
            new FilterMiddleware(static::FILTERABLE_COLUMNS, static::SEARCHABLE_COLUMNS),
            new ValidationMiddleware($this),
            new CreditedFilterMiddleware($this->conversions),
            ...($this->analyticsLinks ? [$this->analyticsLinks] : []),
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
     * Returns validation rules for the GetTransactions endpoint.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            'orderBy' => (new ValidationSet())->addValidation(fn() => new IsAny(['id', 'status', 'dateCreated'])),
            'offset' => (new ValidationSet())->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'credited' => (new ValidationSet())->addValidation(fn() => new IsAny(['0', '1', 'true', 'false'])),
        ];
    }
}
