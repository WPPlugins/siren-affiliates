<?php

namespace Siren\Programs\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Middlewares\FieldResolverMiddleware;
use Siren\Vendor\PHPNomad\Framework\Middlewares\PaginationMiddleware;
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
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Core\Service\Interceptors\ListResponseWrapperInterceptor;
use Siren\Core\Service\Middlewares\FilterMiddleware;
use Siren\Fields\Service\Interceptors\JsonFieldRenderInterceptor;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\ProgramGroups\Core\Datastores\ProgramsProgramGroups\Interfaces\ProgramsProgramGroupsDatastore;
use Siren\Programs\Core\Events\ProgramResolverRegistryInitiated;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Service\Providers\ProgramsServiceConfigurationProvider;
use Siren\Programs\Service\Registries\ProgramFieldResolverRegistry;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for listing programs with filtering, pagination, and field selection.
 *
 * Endpoint: GET /programs
 *
 * Query parameters:
 * - fields: (required) Comma-separated list of fields to include
 * - status: Filter by status (active, inactive, deleted)
 * - incentiveType: Filter by incentive type
 * - incentiveResolverType: Filter by incentive resolver type
 * - units: Filter by currency units
 * - s: Search across name and description
 * - number: Page size (default 10)
 * - offset: Starting position (default 0)
 * - orderBy: Sort column (default 'id')
 * - order: Sort direction ASC/DESC (default 'ASC')
 *
 * Examples:
 * - GET /programs?fields=id,name,status
 * - GET /programs?fields=id,name&status=active
 * - GET /programs?fields=id,name&s=referral
 * - GET /programs?fields=id,name&status=active,inactive (multiple values)
 */
class GetPrograms implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;
    use CanGetResolvedFields;

    /**
     * Columns that can be filtered with exact match.
     */
    protected const FILTERABLE_COLUMNS = ['status', 'incentiveType', 'incentiveResolverType', 'units'];

    /**
     * Columns searched with LIKE when ?s= is provided.
     */
    protected const SEARCHABLE_COLUMNS = ['name', 'description'];

    protected CurrentContextResolverStrategy $currentContextResolver;
    protected EventStrategy $event;
    protected ProgramDatastore $programDatastore;
    protected Response $response;
    protected ProgramsProgramGroupsDatastore $programsProgramGroups;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;
    protected JsonFieldRenderInterceptor $jsonFieldRenderInterceptor;

    public function __construct(
        EventStrategy                        $event,
        ProgramsServiceConfigurationProvider $config,
        Response                             $response,
        ProgramDatastore                     $programDatastore,
        ProgramFieldResolverRegistry         $fieldResolverRegistry,
        AuthPolicyEvaluatorService           $authPolicyEvaluatorService,
        CurrentContextResolverStrategy       $currentContextResolverStrategy,
        ProgramsProgramGroupsDatastore       $programsProgramGroups,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        JsonFieldRenderInterceptor $jsonFieldRenderInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->fieldResolverRegistry = $fieldResolverRegistry;
        $this->event = $event;
        $this->response = $response;
        $this->programDatastore = $programDatastore;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->programsProgramGroups = $programsProgramGroups;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
        $this->jsonFieldRenderInterceptor = $jsonFieldRenderInterceptor;
    }

    /**
     * Retrieves a filtered, paginated list of programs with resolved fields.
     *
     * Filters are built by FilterMiddleware from request parameters and stored
     * in `_filters`. Supports exact match filters on status, incentiveType,
     * incentiveResolverType, units and LIKE search on name, description.
     *
     * @param Request $request The HTTP request with filters, pagination, and fields
     * @return Response Response with status 200 and JSON array of resolved program data
     */
    public function getResponse(Request $request): Response
    {
        try {
            // Get filters built by FilterMiddleware
            $filters = $request->getParam('_filters') ?? [];

            // Filter by programGroupId via junction table
            if ($request->hasParam('programGroupId')) {
                $programGroupId = (int)$request->getParam('programGroupId');
                $filters = $this->addProgramGroupIdFilterToFilters($filters, $programGroupId);
            }

            $programs = $this->programDatastore->where(
                $filters,
                $request->getParam('number') ?? 10,
                $request->getParam('offset') ?? 0,
                $request->getParam('orderBy') ?? 'id',
                $request->getParam('order') ?? 'ASC'
            );

            $fields = $request->getParam('fields');
            $result = $this->getResolvedFields($fields, $programs);

            // Set the estimated count header
            $this->response->setHeader('x-siren-estimated-count', $this->programDatastore->getEstimatedCount());
            $this->response->setHeader('Access-Control-Expose-Headers', 'x-siren-estimated-count');

            $this->response->setJson($result)->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setJson([])->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->response->setError('Something went wrong when fetching program data', 500);
        }

        return $this->response;
    }

    /**
     * Adds program group ID filter by looking up the junction table.
     *
     * Queries the programs-program_groups junction table to find programs
     * assigned to the specified group, then adds an IN clause for those IDs.
     *
     * @param array $filters Existing filters from FilterMiddleware
     * @param int $programGroupId The program group ID to filter by
     * @return array Modified filters with program group match added
     */
    protected function addProgramGroupIdFilterToFilters(array $filters, int $programGroupId): array
    {
        try {
            $junctions = $this->programsProgramGroups->andWhere([
                ['column' => 'groupId', 'operator' => '=', 'value' => $programGroupId]
            ]);

            $programIds = Arr::pluck($junctions, 'programId');

            if (empty($programIds)) {
                // No programs found for this group - return impossible filter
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
                        ['column' => 'id', 'operator' => 'IN', 'value' => $programIds]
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
    public function getMiddleware(Request $request): array
    {
        $this->event->broadcast(new ProgramResolverRegistryInitiated($this->fieldResolverRegistry));

        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Program::class),
            new ValidationMiddleware($this),
            new FilterMiddleware(self::FILTERABLE_COLUMNS, self::SEARCHABLE_COLUMNS),
            new FieldResolverMiddleware($this->fieldResolverRegistry),
            new PaginationMiddleware()
        ];
    }


    /**
     * Returns validation rules for the GetPrograms endpoint request parameters.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name. Validates 'fields' (required string), 'orderBy' (optional string), and 'offset' (optional integer >= 0).
     *
     * @see getResponse()
     */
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
            new ListResponseWrapperInterceptor(),
            $this->jsonFieldRenderInterceptor,
            $this->responseNormalizerInterceptor,
            $this->opportunityIdResponseInterceptor,
        ];
    }
}