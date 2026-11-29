<?php

namespace Siren\Obligations\Rest\Service;

use Siren\Obligations\Rest\Service\Middlewares\RewardsEarnedFilterMiddleware;
use Siren\Obligations\Core\Interfaces\HeldUntilActiveRewards;
use Siren\Obligations\Core\Services\HeldUntilActiveRewardsByCollaborators;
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
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Service\Middlewares\CollaboratorAliasResolverMiddleware;
use Siren\Engagements\Core\Interfaces\CouponCodeHolder;
use Siren\Core\Service\Middlewares\AutoFilterByOwnerMiddleware;
use Siren\Core\Service\Middlewares\FilterMiddleware;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Core\Service\Interceptors\ListResponseWrapperInterceptor;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Events\ObligationResolverRegistryInitiated;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Core\Services\ObligationLookupService;
use Siren\Obligations\Rest\Service\Providers\ObligationsServiceConfigurationProvider;
use Siren\Obligations\Service\Registries\ObligationFieldResolverRegistry;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for retrieving a list of obligations with filtering, pagination, and field selection.
 *
 * Endpoint: GET /obligations
 *
 * Query parameters:
 * - id: Filter by obligation ID, or several comma-separated
 * - collaboratorId: Filter by collaborator ID
 * - status: Filter by obligation status
 * - awardType: Filter by award type
 * - payoutId: Filter by payout ID
 * - holdReason: Filter by why a reward was held for review, such as `own_purchase_unchecked`
 * - heldUntilActive: `1` keeps the rewards that are earned and wait for their collaborator to be
 *                    active: drafts and approved rewards of people on their way in
 * - opportunityId: Filter to obligations whose engagement is for this opportunity. Resolved via
 *                  engagement -> conversion -> obligation through {@see ObligationLookupService};
 *                  combines with the column filters above. Useful for "what's owed because of
 *                  this customer" queries (unbind cascade modal, post-payout chase-back, etc.)
 * - number: Results per page (default 10)
 * - offset: Pagination offset (default 0)
 * - orderBy: Sort field (default 'id')
 * - order: Sort direction (default 'DESC')
 * - fields: Comma-separated list of fields to include in response
 *
 * Available fields (registered via field resolvers):
 * - Core: id, collaboratorId, status, awardType, value, payoutId, dateCreated, dateModified
 * - Extended: collaboratorName, collaboratorEmail, heldUntilActive (earned, and paid once the
 *   collaborator is active)
 *
 * Examples:
 * - GET /obligations
 * - GET /obligations?collaboratorId=1&status=approved
 * - GET /obligations?fields=id,status,collaboratorName,collaboratorEmail
 */
class GetObligations implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use CanGetResolvedFields;

    protected const FILTERABLE_COLUMNS = ['id', 'collaboratorId', 'status', 'awardType', 'payoutId', 'holdReason'];
    protected const SEARCHABLE_COLUMNS = [];

    /**
     * Default fields returned when no ?fields= parameter is provided.
     */
    protected const DEFAULT_FIELDS = [
        'id',
        'collaboratorId',
        'status',
        'awardType',
        'value',
        'payoutId',
        'dateCreated',
        'dateModified',
    ];

    protected ObligationsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ObligationDatastore $datastore;
    protected CollaboratorDatastore $collaboratorDatastore;
    protected CollaboratorAliasesDatastore $aliasDatastore;
    protected ?CouponCodeHolder $couponHolders;
    protected EventStrategy $event;
    protected Response $response;
    protected ObligationLookupService $lookupService;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        EventStrategy                            $event,
        ObligationsServiceConfigurationProvider  $config,
        Response                                 $response,
        ObligationDatastore                      $datastore,
        ObligationFieldResolverRegistry          $fieldResolverRegistry,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolverStrategy,
        CollaboratorDatastore                    $collaboratorDatastore,
        CollaboratorAliasesDatastore             $aliasDatastore,
        ObligationLookupService                  $lookupService,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ?CouponCodeHolder $couponHolders = null,
        protected ?ListTimeZone $listTimeZone = null,
        protected ?HeldUntilActiveRewards $heldUntilActive = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->config = $config;
        $this->datastore = $datastore;
        $this->fieldResolverRegistry = $fieldResolverRegistry;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->aliasDatastore = $aliasDatastore;
        $this->couponHolders = $couponHolders;
        $this->lookupService = $lookupService;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Retrieves a paginated list of obligations with optional filtering and field selection.
     *
     * @param Request $request The HTTP request containing filter, pagination, and field parameters
     * @return Response Response with list of obligations or error
     */
    public function getResponse(Request $request): Response
    {
        try {
            $filters = $request->getParam('_filters') ?? [];
            $number = $request->getParam('number') ?? 10;
            $offset = $request->getParam('offset') ?? 0;
            $orderBy = $request->getParam('orderBy') ?? 'id';
            $order = $request->getParam('order') ?? 'DESC';

            // `opportunityId` isn't a column on the obligations table — it's reachable only by
            // walking engagement -> conversion -> obligation. The lookup service does the walk
            // and returns the matching obligation ids, which we AND into the WHERE clause so the
            // existing column filters (collaboratorId, status, payoutId) compose normally.
            //
            // Empty result set => respond with an empty page immediately. We can't pass an empty
            // IN(...) to the datastore (invalid SQL) and even if we could, scanning the whole
            // table just to return zero rows is wasteful.
            if ($request->hasParam('opportunityId')) {
                $opportunityId = (int) $request->getParam('opportunityId');
                $collaboratorIdParam = $request->getParam('collaboratorId');
                $collaboratorId = $collaboratorIdParam !== null && $collaboratorIdParam !== ''
                    ? (int) $collaboratorIdParam
                    : null;

                $obligationIds = $this->lookupService->findIdsForOpportunity($opportunityId, $collaboratorId);

                if (empty($obligationIds)) {
                    $this->response->setHeader('x-siren-estimated-count', 0);
                    $this->response->setHeader('Access-Control-Expose-Headers', 'x-siren-estimated-count');
                    $this->response->setJson([])->setStatus(200);
                    return $this->response;
                }

                // The datastore reads groups of clauses. A bare clause appended here was
                // dropped without an error, so ?opportunityId= returned every obligation.
                // The filter must be its own AND group.
                $filters[] = [
                    'type' => 'AND',
                    'clauses' => [['column' => 'id', 'operator' => 'IN', 'value' => $obligationIds]],
                ];
            }

            if ((string) $request->getParam('heldUntilActive') === '1') {
                // Rewards that wait for their collaborator to be active. The
                // page is read in one query with the collaborators' status
                // in a subquery, then the rewards are loaded by id.
                $held = $this->heldUntilActive ?? new HeldUntilActiveRewardsByCollaborators($this->collaboratorDatastore, $this->datastore);
                $ids = $held->ids($filters, (int) $number, (int) $offset, (string) $orderBy, (string) $order);
                $byId = [];
                foreach ($ids === [] ? [] : $this->datastore->findMultiple($ids) as $obligation) {
                    $byId[$obligation->getId()] = $obligation;
                }
                /** @var Obligation[] $obligations */
                $obligations = array_values(array_filter(array_map(static fn(int $id) => $byId[$id] ?? null, $ids)));
                $count = $held->count($filters);
            } else {
                /** @var Obligation[] $obligations */
                $obligations = $this->datastore->where($filters, $number, $offset, $orderBy, $order);
                $count = $filters === [] ? $this->datastore->getEstimatedCount() : $this->datastore->countWhere($filters);
            }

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
            $results = $this->getResolvedFields($fields, $obligations);

            $this->response->setHeader('x-siren-estimated-count', $count);
            $this->response->setHeader('Access-Control-Expose-Headers', 'x-siren-estimated-count');
            $this->response->setJson($results)->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setJson([])->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->response->setError('Something went wrong when fetching obligation data', 500);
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
        $this->event->broadcast(new ObligationResolverRegistryInitiated($this->fieldResolverRegistry));

        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Obligation::class),
            // AutoFilterByOwnerMiddleware ensures collaborators only see their own obligations.
            // Admin users bypass this filter and can see all records.
            new AutoFilterByOwnerMiddleware($this->collaboratorDatastore, 'collaboratorId', Obligation::class),
            // Resolve collaborator aliases before filtering
            new CollaboratorAliasResolverMiddleware($this->aliasDatastore, couponHolders: $this->couponHolders),
            new FilterMiddleware(static::FILTERABLE_COLUMNS, static::SEARCHABLE_COLUMNS),
            new ValidationMiddleware($this),
            new DayRangeFilterMiddleware($this->listTimeZone ?? new UtcListTimeZone()),
            new RewardsEarnedFilterMiddleware(),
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
     * Returns validation rules for the GetObligations endpoint.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            'orderBy' => (new ValidationSet())->addValidation(fn() => new IsAny(['id', 'collaboratorId', 'status', 'awardType', 'value', 'dateCreated'])),
            'offset' => (new ValidationSet())->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'opportunityId' => (new ValidationSet())->addValidation(fn() => new IsType(BasicTypes::Integer)),
        ];
    }
}
