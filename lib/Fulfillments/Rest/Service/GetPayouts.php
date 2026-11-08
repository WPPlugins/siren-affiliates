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
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Service\Middlewares\CollaboratorAliasResolverMiddleware;
use Siren\Engagements\Core\Interfaces\CouponCodeHolder;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Core\Service\Middlewares\AutoFilterByOwnerMiddleware;
use Siren\Core\Service\Middlewares\FilterMiddleware;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Core\Service\Interceptors\ListResponseWrapperInterceptor;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Events\PayoutResolverRegistryInitiated;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Fulfillments\Service\Providers\PayoutsServiceConfigurationProvider;
use Siren\Fulfillments\Service\Registries\PayoutFieldResolverRegistry;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for retrieving a list of payouts with filtering, pagination, and field selection.
 *
 * Endpoint: GET /payouts
 *
 * Query parameters:
 * - id: Filter by payout ID, or several comma-separated
 * - fulfillmentId: Filter by fulfillment ID
 * - collaboratorId: Filter by collaborator ID
 * - status: Filter by payout status (paid, unpaid, processing, failed)
 * - currency: Filter by currency
 * - number: Results per page (default 10)
 * - offset: Pagination offset (default 0)
 * - orderBy: Sort field (default 'id')
 * - order: Sort direction (default 'DESC'). Payouts that tie on the sort field follow in id order, the same direction.
 * - fields: Comma-separated list of fields to include in response
 *
 * Available fields (registered via field resolvers):
 * - Core: id, status, value, currency, collaboratorId, fulfillmentId, datePaid, dateCreated, dateModified, dateFailed
 * - Extended: collaboratorName, collaboratorEmail, failureReason (why the last automatic
 *   attempt failed, null unless the session sees the whole org), waitingReason and
 *   dateWaiting (why an unpaid payout waits on its collaborator's payout setup, and
 *   since when, null for a payout that does not wait)
 *
 * Examples:
 * - GET /payouts
 * - GET /payouts?fulfillmentId=1&status=unpaid
 * - GET /payouts?fields=id,status,value,collaboratorName,collaboratorEmail
 */
class GetPayouts implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use CanGetResolvedFields;

    protected const FILTERABLE_COLUMNS = ['id', 'fulfillmentId', 'collaboratorId', 'status', 'currency'];
    protected const SEARCHABLE_COLUMNS = [];

    /**
     * Default fields returned when no ?fields= parameter is provided.
     */
    protected const DEFAULT_FIELDS = [
        'id',
        'status',
        'value',
        'currency',
        'collaboratorId',
        'fulfillmentId',
        'datePaid',
        'dateCreated',
        'dateModified',
        'failureReason',
        'dateFailed',
        'waitingReason',
        'dateWaiting',
    ];

    protected PayoutsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected PayoutDatastore $datastore;
    protected CollaboratorAliasesDatastore $aliasDatastore;
    protected ?CouponCodeHolder $couponHolders;
    protected CollaboratorDatastore $collaboratorDatastore;
    protected EventStrategy $event;
    protected Response $response;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        EventStrategy                         $event,
        PayoutsServiceConfigurationProvider   $config,
        Response                              $response,
        PayoutDatastore                       $datastore,
        PayoutFieldResolverRegistry           $fieldResolverRegistry,
        AuthPolicyEvaluatorService            $authPolicyEvaluatorService,
        CurrentContextResolverStrategy        $currentContextResolverStrategy,
        CollaboratorAliasesDatastore          $aliasDatastore,
        CollaboratorDatastore                 $collaboratorDatastore,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ?CouponCodeHolder $couponHolders = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->config = $config;
        $this->datastore = $datastore;
        $this->fieldResolverRegistry = $fieldResolverRegistry;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->aliasDatastore = $aliasDatastore;
        $this->couponHolders = $couponHolders;
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Retrieves a paginated list of payouts with optional filtering and field selection.
     *
     * @param Request $request The HTTP request containing filter, pagination, and field parameters
     * @return Response Response with list of payouts or error
     */
    public function getResponse(Request $request): Response
    {
        try {
            $filters = $request->getParam('_filters') ?? [];
            $number = $request->getParam('number') ?? 10;
            $offset = $request->getParam('offset') ?? 0;
            $orderBy = $request->getParam('orderBy') ?? 'id';
            $order = $request->getParam('order') ?? 'DESC';

            /** @var Payout[] $payouts */
            $payouts = $this->datastore->where($filters, $number, $offset, $orderBy, $order);
            $count = $filters === [] ? $this->datastore->getEstimatedCount() : $this->datastore->countWhere($filters);

            // Get requested fields or use defaults
            // Support both 'fields' parameter and legacy 'include=extended'
            $fieldsParam = $request->getParam('fields');
            $include = $request->getParam('include') ?? '';

            if ($fieldsParam) {
                $fields = is_array($fieldsParam) ? $fieldsParam : explode(',', $fieldsParam);
            } elseif (str_contains($include, 'extended')) {
                // Legacy support: include=extended returns all fields
                $fields = array_merge(self::DEFAULT_FIELDS, ['collaboratorName', 'collaboratorEmail']);
            } else {
                $fields = self::DEFAULT_FIELDS;
            }

            // Use field resolver pattern
            $results = $this->getResolvedFields($fields, $payouts);

            $this->response->setHeader('x-siren-estimated-count', $count);
            $this->response->setHeader('Access-Control-Expose-Headers', 'x-siren-estimated-count');
            $this->response->setJson($results)->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setJson([])->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->response->setError('Something went wrong when fetching payout data', 500);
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
        $this->event->broadcast(new PayoutResolverRegistryInitiated($this->fieldResolverRegistry));

        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Payout::class),
            // Owner-bound callers (collaborators) see only their own payouts —
            // this is the portal's "did I get paid?" surface.
            new AutoFilterByOwnerMiddleware($this->collaboratorDatastore, 'collaboratorId', Payout::class),
            // Resolve collaborator aliases before filtering
            new CollaboratorAliasResolverMiddleware($this->aliasDatastore, couponHolders: $this->couponHolders),
            new FilterMiddleware(static::FILTERABLE_COLUMNS, static::SEARCHABLE_COLUMNS),
            new ValidationMiddleware($this),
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
     * Returns validation rules for the GetPayouts endpoint.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            'orderBy' => (new ValidationSet())->addValidation(fn() => new IsAny(['id', 'fulfillmentId', 'collaboratorId', 'status', 'value', 'currency', 'dateCreated'])),
            'offset' => (new ValidationSet())->addValidation(fn() => new IsType(BasicTypes::Integer)),
        ];
    }
}
