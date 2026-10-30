<?php

namespace Siren\Fulfillments\Rest\Service;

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
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Fulfillments\Core\Datastores\Payout\Interfaces\PayoutDatastore;
use Siren\Fulfillments\Core\Events\PayoutResolverRegistryInitiated;
use Siren\Fulfillments\Core\Models\Payout;
use Siren\Fulfillments\Service\Providers\PayoutsServiceConfigurationProvider;
use Siren\Fulfillments\Service\Registries\PayoutFieldResolverRegistry;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Core\Service\Middlewares\OwnerAccessMiddlewareFactory;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * GET endpoint for retrieving a single payout by ID with field selection.
 *
 * Endpoint: GET /payouts/{id}
 *
 * Query parameters:
 * - fields: Comma-separated list of fields to include in response.
 *   If omitted, returns default core fields.
 *
 * Available fields (registered via field resolvers):
 * - Core: id, status, value, currency, collaboratorId, fulfillmentId, datePaid, dateCreated, dateModified, dateFailed
 * - Extended: collaboratorName, collaboratorEmail, failureReason (why the last automatic
 *   attempt failed, null unless the session sees the whole org), waitingReason and
 *   dateWaiting (why an unpaid payout waits on its collaborator's payout setup, and
 *   since when, null for a payout that does not wait)
 *
 * Examples:
 * - GET /payouts/1 (returns default fields)
 * - GET /payouts/1?fields=id,status,value,collaboratorName
 * - GET /payouts/1?fields=id,status,collaboratorName,collaboratorEmail
 */
class GetPayoutById implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use CanGetResolvedFields;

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
    protected EventStrategy $event;
    protected Response $response;
    protected LoggerStrategy $logger;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;
    protected OwnerAccessMiddlewareFactory $ownerAccess;

    public function __construct(
        Response                              $response,
        PayoutsServiceConfigurationProvider   $config,
        PayoutDatastore                       $datastore,
        PayoutFieldResolverRegistry           $fieldResolverRegistry,
        EventStrategy                         $event,
        LoggerStrategy                        $logger,
        AuthPolicyEvaluatorService            $authPolicyEvaluatorService,
        CurrentContextResolverStrategy        $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        OwnerAccessMiddlewareFactory $ownerAccess
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->config = $config;
        $this->datastore = $datastore;
        $this->fieldResolverRegistry = $fieldResolverRegistry;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
        $this->ownerAccess = $ownerAccess;
    }

    /**
     * Retrieves a single payout by ID with selected fields.
     *
     * @param Request $request The HTTP request containing 'id' and optional 'fields' parameters
     * @return Response Response with resolved payout data
     */
    public function getResponse(Request $request): Response
    {
        try {
            /** @var Payout $payout */
            $payout = $this->datastore->find($request->getParam('id'));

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
            $result = $this->getResolvedFields($fields, [$payout])[0];

            $this->response->setJson($result)->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setError('No record found with that ID.', 404);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong fetching data from the database.', 500);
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
        return $this->config->getEndpointBase() . '/{id}';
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
            new ValidationMiddleware($this),
            // A collaborator session may read only its own record. Anyone else's answers 404.
            $this->ownerAccess->forRecord($this->datastore),
            new FieldResolverMiddleware($this->fieldResolverRegistry),
        ];
    }

    /**
     * Returns validation rules for the GetPayoutById endpoint.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            'id' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
