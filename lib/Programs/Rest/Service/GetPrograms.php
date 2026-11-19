<?php

namespace Siren\Programs\Rest\Service;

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
use Siren\Core\Service\Interceptors\ListResponseWrapperInterceptor;
use Siren\Core\Service\Middlewares\DefaultFieldsMiddleware;
use Siren\Core\Service\Middlewares\FilterMiddleware;
use Siren\Fields\Service\Interceptors\JsonFieldRenderInterceptor;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastore;
use Siren\Core\Service\Services\RelatedRecordFilterService;
use Siren\Programs\Core\Events\ProgramResolverRegistryInitiated;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Rest\Service\Providers\ProgramsServiceConfigurationProvider;
use Siren\Programs\Service\Registries\ProgramFieldResolverRegistry;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for listing programs with filtering, pagination, and field selection.
 *
 * Endpoint: GET /programs
 *
 * Query parameters:
 * - fields: Comma-separated list of fields to include. Defaults to id, name, description, status, units, incentiveType, incentiveResolverType, createdDate, modifiedDate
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
 * Draft programs are always listed first. The sort applies within the drafts
 * and within the other programs.
 *
 * Examples:
 * - GET /programs?fields=id,name,status
 * - GET /programs?fields=id,name&status=active
 * - GET /programs?fields=id,name&s=referral
 * - GET /programs?fields=id,name&status=active,inactive (multiple values)
 */
class GetPrograms implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    /**
     * Columns the list can be sorted by: the stored columns of the table.
     */
    public const SORTABLE_COLUMNS = ['id', 'name', 'description', 'incentiveType', 'incentiveResolverType', 'status', 'units', 'dateCreated', 'dateModified'];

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

    /**
     * Fields returned when the request sends no ?fields= parameter. They are
     * read straight off the record, so the default list costs no extra lookups.
     */
    protected const DEFAULT_FIELDS = ['id', 'name', 'description', 'status', 'units', 'incentiveType', 'incentiveResolverType', 'createdDate', 'modifiedDate'];

    protected CurrentContextResolverStrategy $currentContextResolver;
    protected EventStrategy $event;
    protected ProgramDatastore $programDatastore;
    protected Response $response;
    protected RelatedRecordFilterService $relatedRecords;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;
    protected JsonFieldRenderInterceptor $jsonFieldRenderInterceptor;
    protected ProgramEngagementTypeDatastore $engagementTypes;

    public function __construct(
        EventStrategy                        $event,
        ProgramsServiceConfigurationProvider $config,
        Response                             $response,
        ProgramDatastore                     $programDatastore,
        ProgramFieldResolverRegistry         $fieldResolverRegistry,
        AuthPolicyEvaluatorService           $authPolicyEvaluatorService,
        CurrentContextResolverStrategy       $currentContextResolverStrategy,
        RelatedRecordFilterService           $relatedRecords,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        JsonFieldRenderInterceptor $jsonFieldRenderInterceptor,
        ProgramEngagementTypeDatastore $engagementTypes
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->fieldResolverRegistry = $fieldResolverRegistry;
        $this->event = $event;
        $this->response = $response;
        $this->programDatastore = $programDatastore;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->relatedRecords = $relatedRecords;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
        $this->jsonFieldRenderInterceptor = $jsonFieldRenderInterceptor;
        $this->engagementTypes = $engagementTypes;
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

            // Filters other features add, such as ?programGroupId= for the
            // programs in a group.
            $filters = $this->relatedRecords->apply(Program::class, $request, $filters);

            // The programs this kind of action triggers. It narrows the query
            // rather than a page, so a match can't fall past the page. A site
            // that reads its programs from Siren Cloud can't answer this, and
            // the failed read lands in the catch below.
            $engagementType = $request->getParam('engagementType');
            if ($engagementType !== null && $engagementType !== '') {
                $ids = array_values(array_unique(array_map('intval', Arr::pluck(
                    $this->engagementTypes->andWhere([
                        ['column' => 'engagementType', 'operator' => '=', 'value' => (string) $engagementType],
                    ]),
                    'programId'
                ))));

                $filters[] = [
                    'type' => 'AND',
                    'clauses' => [
                        // No program uses it: an impossible id lists nothing.
                        $ids === []
                            ? ['column' => 'id', 'operator' => '=', 'value' => -1]
                            : ['column' => 'id', 'operator' => 'IN', 'value' => $ids],
                    ],
                ];
            }

            $programs = $this->getPage(
                $filters,
                (int) ($request->getParam('number') ?? 10),
                (int) ($request->getParam('offset') ?? 0),
                $request->getParam('orderBy') ?? 'id',
                $request->getParam('order') ?? 'ASC'
            );

            $fields = $request->getParam('fields');
            $result = $this->getResolvedFields($fields, $programs);

            // Set the estimated count header
            $this->response->setHeader('x-siren-estimated-count', $filters === [] ? $this->programDatastore->getEstimatedCount() : $this->programDatastore->countWhere($filters));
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
     * Reads one page with the draft programs first. Within the drafts and
     * within the rest, the rows follow the sort the caller picked.
     *
     * The datastore sorts on one column, so the drafts and the other programs
     * are read as two lists that share the caller's filters, and the page is
     * cut from the two laid end to end. That keeps the order on the server and
     * lists every program once across pages.
     *
     * @param array<int, mixed> $filters
     * @return array<int, mixed> The programs on the page, drafts first.
     * @throws DatastoreErrorException
     */
    protected function getPage(array $filters, int $number, int $offset, string $orderBy, string $order): array
    {
        $drafts = [...$filters, ['type' => 'AND', 'clauses' => [['column' => 'status', 'operator' => '=', 'value' => 'draft']]]];
        $others = [...$filters, ['type' => 'AND', 'clauses' => [['column' => 'status', 'operator' => '!=', 'value' => 'draft']]]];
        $number = max(1, $number);
        $draftCount = $this->programDatastore->countWhere($drafts);
        $afterDrafts = $offset - $draftCount;
        $programs = [];

        if ($offset < $draftCount) {
            $programs = $this->programDatastore->where($drafts, max(1, min($number, $draftCount - $offset)), $offset > 0 ? $offset : null, $orderBy, $order);
        }

        $remaining = $number - count($programs);

        if ($remaining < 1) {
            return $programs;
        }

        try {
            return [...$programs, ...$this->programDatastore->where($others, $remaining, $afterDrafts > 0 ? $afterDrafts : null, $orderBy, $order)];
        } catch (RecordNotFoundException $e) {
            // A page of drafts alone is still a page. With nothing at all, the caller answers an empty list.
            if ($programs === []) {
                throw $e;
            }

            return $programs;
        }
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        $this->event->broadcast(new ProgramResolverRegistryInitiated($this->fieldResolverRegistry));

        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Program::class),
            // A request with no ?fields= gets the default set, not a 400.
            new DefaultFieldsMiddleware(self::DEFAULT_FIELDS),
            new ValidationMiddleware($this),
            new FilterMiddleware(self::FILTERABLE_COLUMNS, self::SEARCHABLE_COLUMNS),
            new FieldResolverMiddleware($this->fieldResolverRegistry),
            new PageSizeMiddleware()
        ];
    }


    /**
     * Returns validation rules for the GetPrograms endpoint request parameters.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name. Validates 'fields' (optional string, see DEFAULT_FIELDS), 'orderBy' (optional string), and 'offset' (optional integer >= 0).
     *
     * @see getResponse()
     */
    public function getValidations(): array
    {
        return [
            'fields' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::String)),
            'engagementType' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::String)),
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
            new ListResponseWrapperInterceptor(),
            $this->jsonFieldRenderInterceptor,
            $this->responseNormalizerInterceptor,
            $this->opportunityIdResponseInterceptor,
        ];
    }
}