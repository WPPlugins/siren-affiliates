<?php

namespace Siren\ProgramGroups\Service\Rest;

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
use Siren\Core\Service\Interceptors\ListResponseWrapperInterceptor;
use Siren\Core\Service\Middlewares\FilterMiddleware;
use Siren\ProgramGroups\Core\Datastores\ProgramGroup\Interfaces\ProgramGroupDatastore;
use Siren\ProgramGroups\Core\Events\ProgramGroupResolverRegistryInitiated;
use Siren\ProgramGroups\Core\Models\ProgramGroup;
use Siren\ProgramGroups\Service\Providers\ProgramGroupsServiceConfigurationProvider;
use Siren\ProgramGroups\Service\Registries\ProgramGroupFieldResolverRegistry;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for listing program groups with filtering, pagination, and field selection.
 *
 * Endpoint: GET /program-groups
 *
 * Query parameters:
 * - fields: (required) Comma-separated list of fields to include
 * - sorter: Filter by sorter type
 * - s: Search across name and description
 * - number: Page size (default 10)
 * - offset: Starting position (default 0)
 * - orderBy: Sort column (default 'id')
 * - order: Sort direction ASC/DESC (default 'ASC')
 *
 * Examples:
 * - GET /program-groups?fields=id,name,sorter
 * - GET /program-groups?fields=id,name,programs&sorter=oldestBindingWins
 * - GET /program-groups?fields=id,name,programIds&s=affiliate
 */
class GetProgramGroups implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use WithEndpointBase;
    use CanCreateAuthMiddlewareFromCurrentContext;
    use CanGetResolvedFields;

    /**
     * Columns that can be filtered with exact match.
     */
    protected const FILTERABLE_COLUMNS = ['sorter'];

    /**
     * Columns searched with LIKE when ?s= is provided.
     */
    protected const SEARCHABLE_COLUMNS = ['name', 'description'];

    protected CurrentContextResolverStrategy $currentContextResolver;
    protected EventStrategy $event;
    protected ProgramGroupDatastore $datastore;
    protected Response $response;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        EventStrategy                              $event,
        ProgramGroupsServiceConfigurationProvider  $config,
        Response                                   $response,
        ProgramGroupDatastore                      $datastore,
        ProgramGroupFieldResolverRegistry          $fieldResolverRegistry,
        AuthPolicyEvaluatorService                 $authPolicyEvaluatorService,
        CurrentContextResolverStrategy             $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->fieldResolverRegistry = $fieldResolverRegistry;
        $this->event = $event;
        $this->response = $response;
        $this->datastore = $datastore;
        $this->endpointBaseConfigProvider = $config;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Retrieves a filtered, paginated list of program groups with resolved fields.
     *
     * @param Request $request The HTTP request with filters, pagination, and fields
     * @return Response Response with status 200 and JSON array of resolved program group data
     */
    public function getResponse(Request $request): Response
    {
        try {
            $filters = $request->getParam('_filters') ?? [];

            $programGroups = $this->datastore->where(
                $filters,
                $request->getParam('number') ?? 10,
                $request->getParam('offset') ?? 0,
                $request->getParam('orderBy') ?? 'id',
                $request->getParam('order') ?? 'ASC'
            );

            $fields = $request->getParam('fields');
            $result = $this->getResolvedFields($fields, $programGroups);

            $this->response->setHeader('x-siren-estimated-count', $this->datastore->getEstimatedCount());
            $this->response->setHeader('Access-Control-Expose-Headers', 'x-siren-estimated-count');

            $this->response->setJson($result)->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setJson([])->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->response->setError('Something went wrong when fetching program group data', 500);
        }

        return $this->response;
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        $this->event->broadcast(new ProgramGroupResolverRegistryInitiated($this->fieldResolverRegistry));

        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, ProgramGroup::class),
            new ValidationMiddleware($this),
            new FilterMiddleware(self::FILTERABLE_COLUMNS, self::SEARCHABLE_COLUMNS),
            new FieldResolverMiddleware($this->fieldResolverRegistry),
            new PaginationMiddleware()
        ];
    }

    /**
     * Returns validation rules for the GetProgramGroups endpoint request parameters.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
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
            new ListResponseWrapperInterceptor(), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor,
        ];
    }
}
