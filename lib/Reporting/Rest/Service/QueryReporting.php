<?php

namespace Siren\Reporting\Rest\Service;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Service\Middlewares\CollaboratorAliasResolverMiddleware;
use Siren\Engagements\Core\Interfaces\CouponCodeHolder;
use Siren\Core\Service\Middlewares\AutoFilterByOwnerMiddleware;
use Siren\Reporting\Service\Services\ReportingQueryTranslator;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;
use Siren\Properties\Core\Interfaces\PropertyContextProvider;

/**
 * POST endpoint for querying reporting data.
 *
 * Endpoint: POST /reporting/query
 *
 * Request body:
 * {
 *   "entity": "obligations",
 *   "metrics": ["sum:value"],
 *   "dimensions": ["currency", "status"],
 *   "date_range": "month",
 *   "filters": [["is", "collaboratorId", [123]]]
 * }
 *
 * Response:
 * {
 *   "results": [
 *     {"dimensions": ["USD", "draft"], "metrics": [5000]},
 *     {"dimensions": ["USD", "approved"], "metrics": [12000]}
 *   ],
 *   "meta": {
 *     "entity": "obligations",
 *     "metrics": ["sum:value"],
 *     "dimensions": ["currency", "status"],
 *     "date_range": {"start": "2026-02-01", "end": "2026-02-28"},
 *     "total_rows": 2,
 *     "truncated": false
 *   }
 * }
 */
class QueryReporting implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected ReportingQueryTranslator $translator;
    protected Response $response;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected AuthPolicyEvaluatorService $authPolicyEvaluatorService;
    protected CollaboratorAliasesDatastore $aliasDatastore;
    protected ?CouponCodeHolder $couponHolders;
    protected CollaboratorDatastore $collaboratorDatastore;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;
    protected PropertyContextProvider $propertyContext;

    public function __construct(
        ReportingQueryTranslator $translator,
        Response $response,
        CurrentContextResolverStrategy $currentContextResolverStrategy,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CollaboratorAliasesDatastore $aliasDatastore,
        CollaboratorDatastore $collaboratorDatastore,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        PropertyContextProvider $propertyContext,
        ?CouponCodeHolder $couponHolders = null
    )
    {
        $this->translator = $translator;
        $this->response = $response;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->aliasDatastore = $aliasDatastore;
        $this->couponHolders = $couponHolders;
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
        $this->propertyContext = $propertyContext;
    }

    /**
     * @inheritDoc
     */
    public function getResponse(Request $request): Response
    {
        $entity = $request->getParam('entity');
        $metrics = $request->getParam('metrics', []);
        $metrics = is_array($metrics) ? $metrics : [];

        // Balance and earnings rollups carry no Property, so they cannot be
        // narrowed to the Properties a member may access. Refuse the read
        // instead of returning organization-wide reward totals. Percentile
        // reports read the standings rollup, which carries a Property, and
        // stay available. The gate is the member's access, not the Property
        // they are viewing, so a member with every Property is unaffected.
        if (
            $entity === 'obligations'
            && !$this->hasPercentileMetric($metrics)
            && $this->propertyContext->getAccessiblePropertyIds() !== null
        ) {
            return $this->response->setJson([
                'error' => 'Obligation reports are unavailable for property-limited access.',
            ])->setStatus(403);
        }

        // Get query from request body
        $query = [
            'entity' => $entity,
            'metrics' => $metrics,
            'dimensions' => $request->getParam('dimensions', []),
            'date_range' => $request->getParam('date_range'),
            'filters' => $this->enforceOwnerScope($request),
            'order_by' => $request->getParam('order_by'),
            'limit' => $request->getParam('limit'),
        ];

        // Translate query to results
        $result = $this->translator->translate($query);

        // The translator reports a query shape it cannot serve by embedding a
        // `meta.error` in an otherwise-200-shaped body. Surface that as a 422 so
        // clients can actually detect the failure instead of parsing an empty
        // 200 as a valid (but empty) result set.
        $meta = Arr::get($result, 'meta');
        $isUnsupported = is_array($meta) && isset($meta['error']);

        $this->response->setJson($result)->setStatus($isUnsupported ? 422 : 200);

        return $this->response;
    }

    /** @param mixed[] $metrics */
    protected function hasPercentileMetric(array $metrics): bool
    {
        foreach ($metrics as $metric) {
            if (is_string($metric) && str_starts_with($metric, 'percentile:')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Force an owner-bound caller's reports to their OWN collaboratorId.
     *
     * AutoFilterByOwnerMiddleware resolves the caller's collaborator and
     * stamps the 'collaboratorId' request param — but ONLY for owner-bound
     * callers (org-wide holders are left unstamped). The translator reads
     * filters from the BODY, which the caller controls, so without this the
     * owner scope is silently dropped and any collaborator can report on any
     * peer (or the whole org) by editing the request. When the param is
     * present we strip every client-supplied collaboratorId filter and
     * substitute the proven id; when it is absent (an org-wide reader) the
     * body filters stand.
     *
     * @return array<int, mixed>
     */
    protected function enforceOwnerScope(Request $request): array
    {
        $filters = $request->getParam('filters', []);
        $filters = is_array($filters) ? $filters : [];
        $ownCollaboratorId = $request->getParam('collaboratorId');

        if ($ownCollaboratorId === null || $ownCollaboratorId === '') {
            return $filters; // Org-wide reader — no forced scope.
        }

        $scoped = array_values(array_filter(
            $filters,
            fn ($filter) => !(is_array($filter) && ($filter[1] ?? null) === 'collaboratorId')
        ));

        $scoped[] = ['is', 'collaboratorId', [(int) $ownCollaboratorId]];

        return $scoped;
    }

    /**
     * @inheritDoc
     */
    public function getMethod(): string
    {
        return Method::Post;
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return '/reporting/query';
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        return [
            'entity' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::String)),
            'metrics' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Array)),
            'dimensions' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Array)),
            'filters' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Array)),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Collaborator::class),
            new CollaboratorAliasResolverMiddleware($this->aliasDatastore, couponHolders: $this->couponHolders),
            new AutoFilterByOwnerMiddleware($this->collaboratorDatastore, 'collaboratorId', Collaborator::class),
            new ValidationMiddleware($this),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
