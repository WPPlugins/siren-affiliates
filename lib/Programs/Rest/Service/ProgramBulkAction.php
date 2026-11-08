<?php

namespace Siren\Programs\Rest\Service;

use Siren\Core\Core\Exceptions\DeletionBlockedException;
use Siren\Core\Core\Models\PermanentDeletePolicy;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interceptors\EventInterceptor;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Events\ProgramStatusChanged;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Rest\Service\Providers\ProgramsServiceConfigurationProvider;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Core\Core\Services\CurrentMemberId;
use Siren\Core\Service\Services\StatusBulkActionService;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * Bulk action endpoint for performing operations on multiple programs at once.
 *
 * Endpoint: POST /programs/bulk
 *
 * Request format:
 * {
 *   "action": "activate|deactivate|delete|restore|permanent_delete",
 *   "ids": [1, 2, 3]
 * }
 *
 * Response format:
 * {
 *   "success": true,
 *   "affected": 3
 * }
 *
 * Actions:
 * - activate: Sets status to 'active'
 * - deactivate: Sets status to 'inactive'
 * - delete: Sets status to 'deleted' (soft delete)
 * - restore: Sets status to 'inactive' (restores from trash for review)
 * - permanent_delete: Permanently removes records from the database
 *
 * Authorization is based on the action type: activate/deactivate/restore require Update permission,
 * delete and permanent_delete require Delete permission.
 *
 * @see \Siren\Programs\Rest\Service\DeleteProgram For single-item delete (with two-stage behavior)
 * @see \Siren\Programs\Rest\Service\UpdateProgram For single-item update
 */
class ProgramBulkAction implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    private const ACTION_AUTH_MAP = [
        'activate' => ActionTypes::Update,
        'deactivate' => ActionTypes::Update,
        'restore' => ActionTypes::Update,
        'delete' => ActionTypes::Delete,
        'permanent_delete' => ActionTypes::Delete,
    ];

    private const ACTION_STATUS_MAP = [
        'activate' => 'active',
        'deactivate' => 'inactive',
        'restore' => 'inactive',
        'delete' => 'deleted',
    ];

    protected ProgramsServiceConfigurationProvider $endpointBaseConfigProvider;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ProgramDatastore $datastore;
    protected EventStrategy $event;
    protected Response $response;
    protected StatusBulkActionService $statusBulkActions;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    protected ReferencedRecordsMiddlewareFactory $references;

    public function __construct(
        Response                             $response,
        ProgramsServiceConfigurationProvider $config,
        ProgramDatastore                     $datastore,
        StatusBulkActionService              $statusBulkActions,
        EventStrategy                        $event,
        AuthPolicyEvaluatorService           $authPolicyEvaluatorService,
        CurrentContextResolverStrategy       $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ReferencedRecordsMiddlewareFactory $references,
        protected ?CurrentMemberId $member = null
    ) {
        $this->references = $references;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->datastore = $datastore;
        $this->statusBulkActions = $statusBulkActions;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Executes the bulk action on the specified program IDs.
     *
     * For status-change actions (activate, deactivate, delete), updates the status field.
     * For permanent_delete, removes records from the database entirely.
     *
     * @param Request $request The HTTP request containing 'action' and 'ids' parameters
     * @return Response Response with success status and count of affected records
     */
    public function getResponse(Request $request): Response
    {
        // 'permanent_delete' hard-deletes; the ACTION_STATUS_MAP actions write a
        // status. The shared service owns the iterate/try-catch/count loop; the
        // action set is already constrained by getValidations().
        try {
            $affected = $this->statusBulkActions->apply(
                $this->datastore,
                (string) $request->getParam('action'),
                $request->getParam('ids') ?? [],
                self::ACTION_STATUS_MAP,
                ['permanent_delete'],
                new PermanentDeletePolicy('program', [self::ACTION_STATUS_MAP['delete']], Program::class),
                fn(int $id, string $status, ?string $previous = null) => $this->event->broadcast(new ProgramStatusChanged($id, $status, $previous, $this->member?->get()))
            );
        } catch (DeletionBlockedException $e) {
            // Nothing was deleted. The message says which records are in the
            // way and why.
            $this->response->setError($e->getMessage(), 409);
            return $this->response;
        }

        $this->response->setJson(['success' => true, 'affected' => $affected])->setStatus(200);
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
        return $this->endpointBaseConfigProvider->getEndpointBase() . '/bulk';
    }

    /**
     * Returns middleware stack with dynamic auth based on the requested action.
     *
     * @param Request $request The HTTP request containing the 'action' parameter
     * @return array Middleware stack
     */
    public function getMiddleware(Request $request): array
    {
        $action = $request->getParam('action') ?? 'activate';
        $authType = self::ACTION_AUTH_MAP[$action] ?? ActionTypes::Update;

        return [
            $this->createAuthMiddlewareFromCurrentContext($authType, Program::class),
            new ValidationMiddleware($this),
            // Caps the list, and keeps only ids that exist in the caller's scope.
            $this->references->forBulkIds($this->datastore),
        ];
    }

    /**
     * Returns validation rules for the bulk action request parameters.
     *
     * @return array<string, ValidationSet> Validation sets keyed by parameter name
     */
    public function getValidations(): array
    {
        return [
            'action' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsAny(['activate', 'deactivate', 'restore', 'delete', 'permanent_delete'])),
            'ids' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Array)),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        $action = $request->getParam('action') ?? 'activate';
        $authType = self::ACTION_AUTH_MAP[$action] ?? ActionTypes::Update;

        return [
            new EventInterceptor(fn() => new ProgramActionEvent($authType, $request, $response), $this->event), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}
