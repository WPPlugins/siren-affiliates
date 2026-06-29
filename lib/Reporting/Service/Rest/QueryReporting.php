<?php

namespace Siren\Reporting\Service\Rest;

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
use Siren\Core\Service\Middlewares\AutoFilterByOwnerMiddleware;
use Siren\Reporting\Service\Services\ReportingQueryTranslator;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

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
 *     {"dimensions": ["USD", "pending"], "metrics": [5000]},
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
    protected CollaboratorDatastore $collaboratorDatastore;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        ReportingQueryTranslator $translator,
        Response $response,
        CurrentContextResolverStrategy $currentContextResolverStrategy,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CollaboratorAliasesDatastore $aliasDatastore,
        CollaboratorDatastore $collaboratorDatastore,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    )
    {
        $this->translator = $translator;
        $this->response = $response;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->aliasDatastore = $aliasDatastore;
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * @inheritDoc
     */
    public function getResponse(Request $request): Response
    {
        // Get query from request body
        $query = [
            'entity' => $request->getParam('entity'),
            'metrics' => $request->getParam('metrics', []),
            'dimensions' => $request->getParam('dimensions', []),
            'date_range' => $request->getParam('date_range'),
            'filters' => $request->getParam('filters', []),
            'order_by' => $request->getParam('order_by'),
            'limit' => $request->getParam('limit'),
        ];

        // Translate query to results
        $result = $this->translator->translate($query);

        $this->response->setJson($result)->setStatus(200);

        return $this->response;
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
            new CollaboratorAliasResolverMiddleware($this->aliasDatastore),
            new AutoFilterByOwnerMiddleware($this->collaboratorDatastore, 'collaboratorId', Collaborator::class),
            new ValidationMiddleware($this),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
