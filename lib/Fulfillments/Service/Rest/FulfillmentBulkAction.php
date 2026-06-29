<?php

namespace Siren\Fulfillments\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Fulfillments\Core\Datastores\Fulfillment\Interfaces\FulfillmentDatastore;
use Siren\Fulfillments\Core\Models\Fulfillment;
use Siren\Fulfillments\Service\Providers\FulfillmentsServiceConfigurationProvider;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * POST endpoint for performing bulk actions on fulfillments.
 *
 * Endpoint: POST /fulfillments/bulk
 *
 * Request body:
 * - action: The action to perform (process, complete, fail, delete)
 * - ids: Array of fulfillment IDs to act upon
 *
 * Actions:
 * - process: Set status to 'processing' (from pending only)
 * - complete: Set status to 'complete' (from processing only)
 * - fail: Set status to 'failed' (from pending or processing)
 * - delete: Permanently remove fulfillments
 *
 * Response:
 * - success: boolean
 * - affected: number of records affected
 *
 * Examples:
 * - POST /fulfillments/bulk {"action": "process", "ids": [1, 2, 3]}
 */
class FulfillmentBulkAction implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    private const ACTION_AUTH_MAP = [
        'process' => ActionTypes::Update,
        'complete' => ActionTypes::Update,
        'fail' => ActionTypes::Update,
        'delete' => ActionTypes::Delete,
    ];

    private const ACTION_STATUS_MAP = [
        'process' => 'processing',
        'complete' => 'complete',
        'fail' => 'failed',
    ];

    protected FulfillmentsServiceConfigurationProvider $config;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected FulfillmentDatastore $datastore;
    protected Response $response;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                                 $response,
        FulfillmentsServiceConfigurationProvider $config,
        FulfillmentDatastore                     $datastore,
        AuthPolicyEvaluatorService               $authPolicyEvaluatorService,
        CurrentContextResolverStrategy           $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->response = $response;
        $this->config = $config;
        $this->datastore = $datastore;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Performs the bulk action on the specified fulfillments.
     *
     * @param Request $request The HTTP request containing action and ids
     * @return Response Response with success status and affected count
     */
    public function getResponse(Request $request): Response
    {
        $action = $request->getParam('action');
        $ids = $request->getParam('ids');
        $affected = 0;

        if ($action === 'delete') {
            foreach ($ids as $id) {
                try {
                    $this->datastore->delete((int) $id);
                    $affected++;
                } catch (RecordNotFoundException $e) {
                    // Skip non-existent records
                } catch (DatastoreErrorException $e) {
                    // Skip records that can't be deleted
                }
            }
        } else {
            $newStatus = self::ACTION_STATUS_MAP[$action] ?? null;
            if ($newStatus) {
                foreach ($ids as $id) {
                    try {
                        /** @var Fulfillment $fulfillment */
                        $fulfillment = $this->datastore->find((int) $id);

                        // Validate state transitions
                        $canTransition = $this->canTransition($fulfillment->getStatus(), $action);
                        if ($canTransition) {
                            $this->datastore->update((int) $id, ['status' => $newStatus]);
                            $affected++;
                        }
                    } catch (RecordNotFoundException $e) {
                        // Skip non-existent records
                    } catch (DatastoreErrorException $e) {
                        // Skip records that can't be updated
                    }
                }
            }
        }

        $this->response->setJson(['success' => true, 'affected' => $affected])->setStatus(200);

        return $this->response;
    }

    /**
     * Checks if a state transition is valid for the given action.
     *
     * @param string $currentStatus The current fulfillment status
     * @param string $action The action being performed
     * @return bool True if the transition is allowed
     */
    protected function canTransition(string $currentStatus, string $action): bool
    {
        return match ($action) {
            'process' => $currentStatus === 'pending',
            'complete' => $currentStatus === 'processing',
            'fail' => in_array($currentStatus, ['pending', 'processing']),
            default => false,
        };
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
        return $this->config->getEndpointBase() . '/bulk';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        $action = $request->getParam('action') ?? 'process';
        $authType = self::ACTION_AUTH_MAP[$action] ?? ActionTypes::Update;

        return [
            $this->createAuthMiddlewareFromCurrentContext($authType, Fulfillment::class),
            new ValidationMiddleware($this),
        ];
    }

    /**
     * Returns validation rules for the FulfillmentBulkAction endpoint.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            'action' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsAny(['process', 'complete', 'fail', 'delete'])),
            'ids' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Array)),
        ];
    }
    public function getInterceptors(Request $request, Response $response): array
    {
        return [$this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor];
    }
}
