<?php

namespace Siren\Collaborators\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Middlewares\FieldResolverMiddleware;
use Siren\Vendor\PHPNomad\Framework\Middlewares\PaginationMiddleware;
use Siren\Vendor\PHPNomad\Framework\Traits\CanGetResolvedFields;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interceptors\EventInterceptor;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Traits\WithEndpointBase;
use Siren\Vendor\PHPNomad\Rest\Validations\IsGreaterThan;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Core\Events\CollaboratorResolverRegistryInitiated;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore;
use Siren\Distributions\Core\Interfaces\CollaboratorsDistributorsDatastore;
use Siren\Collaborators\Service\Providers\CollaboratorsServiceConfigurationProvider;
use Siren\Collaborators\Service\Registries\CollaboratorFieldResolverRegistry;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Core\Service\Interceptors\ListResponseWrapperInterceptor;
use Siren\Core\Service\Middlewares\FilterMiddleware;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for listing collaborators with filtering, pagination, and field selection.
 *
 * Endpoint: GET /collaborators
 *
 * Query parameters:
 * - fields: (required) Comma-separated list of fields to include
 * - status: Filter by status
 * - fullName: Filter by exact full name
 * - nickname: Filter by exact nickname
 * - email: Filter by exact email
 * - s: Search across fullName, nickname, email, and alias codes
 * - number: Page size (default 10)
 * - offset: Starting position (default 0)
 * - orderBy: Sort column (default 'id')
 * - order: Sort direction ASC/DESC (default 'ASC')
 *
 * Examples:
 * - GET /collaborators?fields=id,fullName,status
 * - GET /collaborators?fields=id,fullName&status=active
 * - GET /collaborators?fields=id,fullName&s=john (searches name, email, and alias codes)
 */
class GetCollaborators implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use WithEndpointBase;
    use CanGetResolvedFields;

    /**
     * Columns that can be filtered with exact match.
     */
    protected const FILTERABLE_COLUMNS = ['status', 'fullName', 'nickname', 'email'];

    /**
     * Columns searched with LIKE when ?s= is provided.
     */
    protected const SEARCHABLE_COLUMNS = ['fullName', 'nickname', 'email'];

    protected Response $response;
    protected CollaboratorDatastore $collaborators;
    protected EventStrategy $event;
    protected CollaboratorAliasesDatastore $aliases;
    protected CollaboratorsDistributorsDatastore $collaboratorsDistributors;
    protected CollaboratorsProgramsDatastore $collaboratorsPrograms;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        CollaboratorsServiceConfigurationProvider $config,
        Response                                  $response,
        CollaboratorAliasesDatastore              $aliasesDatastore,
        CurrentContextResolverStrategy            $contextResolverStrategy,
        CollaboratorDatastore                     $collaboratorDatastore,
        AuthPolicyEvaluatorService                $authPolicyEvaluatorService,
        CollaboratorFieldResolverRegistry         $collaboratorResolverRegistry,
        EventStrategy                             $event,
        CollaboratorsDistributorsDatastore        $collaboratorsDistributors,
        CollaboratorsProgramsDatastore            $collaboratorsPrograms,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->aliases = $aliasesDatastore;
        $this->event = $event;
        $this->collaborators = $collaboratorDatastore;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $contextResolverStrategy;
        $this->fieldResolverRegistry = $collaboratorResolverRegistry;
        $this->collaboratorsDistributors = $collaboratorsDistributors;
        $this->collaboratorsPrograms = $collaboratorsPrograms;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Retrieves a filtered, paginated list of collaborators with resolved fields.
     *
     * Filters are built by FilterMiddleware from request parameters and stored
     * in `_filters`. Additionally, when ?s= is provided, this endpoint searches
     * collaborator alias codes and includes matching collaborators in results.
     *
     * @param Request $request The HTTP request with filters, pagination, and fields
     * @return Response Response with status 200 and JSON array of resolved collaborator data
     */
    public function getResponse(Request $request): Response
    {
        try {
            // Get filters built by FilterMiddleware
            $filters = $request->getParam('_filters') ?? [];

            // Extend search to include collaborator alias codes
            if ($request->hasParam('s') && trim($request->getParam('s')) !== '') {
                $searchTerm = trim($request->getParam('s'));
                $filters = $this->addAliasSearchToFilters($filters, $searchTerm);
            }

            // Filter by programId via junction table
            if ($request->hasParam('programId')) {
                $programId = (int)$request->getParam('programId');
                $filters = $this->addProgramIdFilterToFilters($filters, $programId);
            }

            // Filter by distributorId via junction table
            if ($request->hasParam('distributorId')) {
                $distributorId = (int)$request->getParam('distributorId');
                $filters = $this->addDistributorIdFilterToFilters($filters, $distributorId);
            }

            $collaborators = $this->collaborators->where(
                $filters,
                $request->getParam('number') ?? 10,
                $request->getParam('offset') ?? 0,
                $request->getParam('orderBy') ?? 'id',
                $request->getParam('order') ?? 'ASC'
            );

            $fields = $request->getParam('fields');
            $result = $this->getResolvedFields($fields, $collaborators);

            // Set the estimated count header
            $this->response->setHeader('x-siren-estimated-count', $this->collaborators->getEstimatedCount());
            $this->response->setHeader('Access-Control-Expose-Headers', 'x-siren-estimated-count');

            $this->response->setJson($result)->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setJson([])->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->response->setError('Something went wrong when fetching collaborator data', 500);
        }

        return $this->response;
    }

    /**
     * Adds alias code search to the OR filter clauses.
     *
     * When searching, also find collaborators whose alias codes match the search term.
     *
     * @param array $filters Existing filters from FilterMiddleware
     * @param string $searchTerm The search term
     * @return array Modified filters with alias matches added
     */
    protected function addAliasSearchToFilters(array $filters, string $searchTerm): array
    {
        try {
            $aliases = $this->aliases->andWhere([
                ['column' => 'code', 'operator' => 'LIKE', 'value' => '%' . $searchTerm . '%']
            ]);

            if (!empty($aliases)) {
                $collaboratorIds = Arr::pluck($aliases, 'collaboratorId');

                // Find or create the OR filter group and add the alias clause
                $orIndex = null;
                foreach ($filters as $index => $filter) {
                    if (($filter['type'] ?? '') === 'OR') {
                        $orIndex = $index;
                        break;
                    }
                }

                if ($orIndex !== null) {
                    $filters[$orIndex]['clauses'][] = [
                        'column' => 'id',
                        'operator' => 'IN',
                        'value' => $collaboratorIds
                    ];
                } else {
                    // Create new OR group with just the alias clause
                    $filters[] = [
                        'type' => 'OR',
                        'clauses' => [
                            ['column' => 'id', 'operator' => 'IN', 'value' => $collaboratorIds]
                        ]
                    ];
                }
            }
        } catch (RecordNotFoundException $e) {
            // No matching aliases, don't modify filters
        }

        return $filters;
    }

    /**
     * Adds program ID filter by looking up the junction table.
     *
     * Queries the collaborators-programs junction table to find collaborators
     * enrolled in the specified program, then adds an IN clause for those IDs.
     *
     * @param array $filters Existing filters from FilterMiddleware
     * @param int $programId The program ID to filter by
     * @return array Modified filters with program match added
     */
    protected function addProgramIdFilterToFilters(array $filters, int $programId): array
    {
        try {
            $junctions = $this->collaboratorsPrograms->andWhere([
                ['column' => 'programId', 'operator' => '=', 'value' => $programId]
            ]);

            $collaboratorIds = Arr::pluck($junctions, 'collaboratorId');

            if (empty($collaboratorIds)) {
                // No collaborators found for this program - return impossible filter
                $filters[] = [
                    'type' => 'AND',
                    'clauses' => [
                        ['column' => 'id', 'operator' => '=', 'value' => -1]
                    ]
                ];
            } else {
                $filters[] = [
                    'type' => 'AND',
                    'clauses' => [
                        ['column' => 'id', 'operator' => 'IN', 'value' => $collaboratorIds]
                    ]
                ];
            }
        } catch (RecordNotFoundException $e) {
            // No junctions found - return impossible filter to get empty results
            $filters[] = [
                'type' => 'AND',
                'clauses' => [
                    ['column' => 'id', 'operator' => '=', 'value' => -1]
                ]
            ];
        }

        return $filters;
    }

    /**
     * Adds distributor ID filter by looking up the junction table.
     *
     * Queries the collaborators-distributors junction table to find collaborators
     * assigned to the specified distributor, then adds an IN clause for those IDs.
     *
     * @param array $filters Existing filters from FilterMiddleware
     * @param int $distributorId The distributor ID to filter by
     * @return array Modified filters with distributor match added
     */
    protected function addDistributorIdFilterToFilters(array $filters, int $distributorId): array
    {
        try {
            $junctions = $this->collaboratorsDistributors->andWhere([
                ['column' => 'distributorId', 'operator' => '=', 'value' => $distributorId]
            ]);

            $collaboratorIds = Arr::pluck($junctions, 'collaboratorId');

            if (empty($collaboratorIds)) {
                // No collaborators found for this distributor - return impossible filter
                $filters[] = [
                    'type' => 'AND',
                    'clauses' => [
                        ['column' => 'id', 'operator' => '=', 'value' => -1]
                    ]
                ];
            } else {
                $filters[] = [
                    'type' => 'AND',
                    'clauses' => [
                        ['column' => 'id', 'operator' => 'IN', 'value' => $collaboratorIds]
                    ]
                ];
            }
        } catch (RecordNotFoundException $e) {
            // No junctions found - return impossible filter to get empty results
            $filters[] = [
                'type' => 'AND',
                'clauses' => [
                    ['column' => 'id', 'operator' => '=', 'value' => -1]
                ]
            ];
        }

        return $filters;
    }

    /** @inheritDoc */
    public function getMethod(): string
    {
        return Method::Get;
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        $this->event->broadcast(new CollaboratorResolverRegistryInitiated($this->fieldResolverRegistry));

        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Collaborator::class),
            new ValidationMiddleware($this),
            new FilterMiddleware(self::FILTERABLE_COLUMNS, self::SEARCHABLE_COLUMNS),
            new FieldResolverMiddleware($this->fieldResolverRegistry),
            new PaginationMiddleware()
        ];
    }

    /** @inheritDoc */
    protected function getEndpointTail(): string
    {
        return '';
    }

    /** @inheritDoc */
    public function getValidations(): array
    {
        return [
            'fields' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::String)),
            'orderBy' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::String)),
            'offset' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Integer))
                ->addValidation(fn() => new IsGreaterThan(-1))
        ];
    }

    /** @inheritDoc */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new ListResponseWrapperInterceptor(),
            new EventInterceptor(fn() => new CollaboratorActionEvent(ActionTypes::Read, $request, $response), $this->event),
            $this->responseNormalizerInterceptor,
            $this->opportunityIdResponseInterceptor
        ];
    }
}