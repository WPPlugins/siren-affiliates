<?php

namespace Siren\Collaborators\Rest\Service;

use Siren\Core\Core\Exceptions\BulkDeleteInterruptedException;
use Siren\Core\Core\Exceptions\DeletionBlockedException;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use InvalidArgumentException;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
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
use Siren\Collaborators\Core\Exceptions\CollaboratorDeletionRefusedException;
use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Services\Exceptions\SignupEmailFailedException;
use Siren\Collaborators\Core\Services\CollaboratorBulkActionService;
use Siren\Collaborators\Service\Providers\CollaboratorsServiceConfigurationProvider;
use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Core\Service\Rest\ApiErrorCode;
use Siren\Core\Service\Middlewares\OwnerAccessMiddlewareFactory;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * Bulk action endpoint for performing operations on multiple collaborators at once.
 *
 * Endpoint: POST /collaborators/bulk
 *
 * Request format:
 * {
 *   "action": "activate|reject|deactivate|restore|delete|permanent_delete|addToProgram|removeFromProgram|sendSignupEmail",
 *   "ids": [1, 2, 3],
 *   "programId": 1  // Required for addToProgram/removeFromProgram
 * }
 *
 * Response format:
 * {
 *   "success": true,
 *   "affected": 3
 * }
 *
 * Actions:
 * - activate: Sets status to 'active'. An applicant it approves gets the approved email.
 * - reject: Sets status to 'rejected'. An applicant it declines gets the declined email.
 * - deactivate: Sets status to 'inactive'
 * - restore: Sets status to 'inactive' (restores from trash for review)
 * - delete: Sets status to 'deleted' (soft delete)
 * - permanent_delete: Permanently removes records from the database
 * - addToProgram: Adds collaborators to a program (requires programId)
 * - removeFromProgram: Removes collaborators from a program (requires programId)
 * - sendSignupEmail: Sends the signup/registration email to each collaborator
 *
 * Authorization is based on the action type: activate/reject/deactivate/restore require Update permission,
 * delete and permanent_delete require Delete permission.
 *
 * @see \Siren\Collaborators\Rest\Service\DeleteCollaborator For single-item delete (with two-stage behavior)
 * @see \Siren\Collaborators\Rest\Service\UpdateCollaborator For single-item update
 */
class CollaboratorBulkAction implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    private const ACTION_AUTH_MAP = [
        'activate' => ActionTypes::Update,
        'reject' => ActionTypes::Update,
        'deactivate' => ActionTypes::Update,
        'restore' => ActionTypes::Update,
        'delete' => ActionTypes::Delete,
        'permanent_delete' => ActionTypes::Delete,
        'addToProgram' => ActionTypes::Update,
        'removeFromProgram' => ActionTypes::Update,
        'addToDistributor' => ActionTypes::Update,
        'removeFromDistributor' => ActionTypes::Update,
        'sendSignupEmail' => ActionTypes::Update,
    ];

    /** Stable error code for a signup email that could not be sent. Clients branch on it. */
    public const SIGNUP_EMAIL_FAILED = 'signup_email_failed';

    protected CollaboratorsServiceConfigurationProvider $endpointBaseConfigProvider;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected CollaboratorBulkActionService $bulkActionService;
    protected EventStrategy $event;
    protected Response $response;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;
    protected OwnerAccessMiddlewareFactory $ownerAccess;

    protected ReferencedRecordsMiddlewareFactory $references;
    protected CollaboratorDatastore $bulkRecords;

    public function __construct(
        Response                                  $response,
        CollaboratorsServiceConfigurationProvider $config,
        CollaboratorBulkActionService             $bulkActionService,
        EventStrategy                             $event,
        AuthPolicyEvaluatorService                $authPolicyEvaluatorService,
        CurrentContextResolverStrategy            $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        OwnerAccessMiddlewareFactory $ownerAccess,
        ReferencedRecordsMiddlewareFactory $references,
        CollaboratorDatastore $bulkRecords
    ) {
        $this->references = $references;
        $this->bulkRecords = $bulkRecords;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->bulkActionService = $bulkActionService;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
        $this->ownerAccess = $ownerAccess;
    }

    /**
     * Executes the bulk action on the specified collaborator IDs.
     *
     * All of the branching is owned by {@see CollaboratorBulkActionService}:
     * plain status writes, permanent deletes, program membership (with its
     * existence check and event broadcasts), actions other features add such
     * as distributor membership, and signup-email re-sends. This controller only
     * translates the request into that call and maps the service's input-error
     * signals to HTTP: a bad request (missing id / unknown action) to 400, a
     * missing program or other named record to 404, and a signup email
     * that could not be sent to 502 — the response never claims a send that did
     * not happen.
     *
     * @param Request $request The HTTP request containing 'action' and 'ids' parameters
     * @return Response Response with success status and count of affected records
     */
    public function getResponse(Request $request): Response
    {
        try {
            $affected = $this->bulkActionService->apply(
                (string) $request->getParam('action'),
                $request->getParam('ids') ?? [],
                (int) $request->getParam('programId'),
                $request->getParams()
            );
        } catch (DeletionBlockedException $e) {
            // Nothing was deleted. The message says which records are in the
            // way and why, so the person can act on it.
            $this->response->setError($e->getMessage(), 409);
            return $this->response;
        } catch (RecordNotFoundException $e) {
            $this->response->setError($e->getMessage(), 404);
            return $this->response;
        } catch (CollaboratorDeletionRefusedException $e) {
            // A permanent delete named a collaborator who is still owed a
            // payout, and was refused before any collaborator was deleted.
            return ApiErrorCode::respond($this->response, $e->getMessage(), 422, ApiErrorCode::COLLABORATOR_DELETION_REFUSED);
        } catch (BulkDeleteInterruptedException $e) {
            // The guard refused a collaborator after earlier ones were deleted.
            // The message names who was deleted, who was refused and who was
            // not tried.
            return ApiErrorCode::respond($this->response, $e->getMessage(), 422, ApiErrorCode::COLLABORATOR_DELETION_REFUSED);
        } catch (InvalidArgumentException $e) {
            $this->response->setError($e->getMessage(), 400);
            return $this->response;
        } catch (SignupEmailFailedException $e) {
            // The signup email did not go out. Saying so is the whole point:
            // this endpoint used to answer 200 while nothing was ever mailed.
            //
            // The exception's own message names the technical cause, such as
            // the environment variables a mail transport needs. The service
            // has already logged it. A customer gets a plain sentence and a
            // stable code instead, because they cannot act on the cause.
            $this->response->setJson([
                'error' => [
                    'message' => self::describeSignupEmailFailure($e->getSentCount(), $e->getFailedCount()),
                    'context' => [
                        'type' => self::SIGNUP_EMAIL_FAILED,
                        'sent' => $e->getSentCount(),
                        'failed' => $e->getFailedCount(),
                    ],
                ],
            ])->setStatus(502);
            return $this->response;
        }

        $this->response->setJson(['success' => true, 'affected' => $affected])->setStatus(200);
        return $this->response;
    }

    /**
     * The sentence a customer reads when signup emails could not be sent. It
     * says what happened and what to do, and nothing about the cause.
     */
    protected static function describeSignupEmailFailure(int $sent, int $failed): string
    {
        $advice = 'Please try again or contact support.';

        if ($sent <= 0) {
            return 'Email could not be sent. ' . $advice;
        }

        return 'Signup email sent to ' . $sent . ' collaborator(s). ' . $failed . ' could not be sent. ' . $advice;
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
            $this->createAuthMiddlewareFromCurrentContext($authType, Collaborator::class),
            // Collaborators hold Update on their own record so the portal
            // profile works. That grant must not reach the bulk route, which
            // changes status and program membership for any id it is given.
            $this->ownerAccess->orgWideOnly(),
            new ValidationMiddleware($this),
            // Caps the list, and keeps only ids that exist in the caller's scope.
            $this->references->forBulkIds($this->bulkRecords),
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
                ->addValidation(fn() => new IsAny(['activate', 'reject', 'deactivate', 'restore', 'delete', 'permanent_delete', 'addToProgram', 'removeFromProgram', 'addToDistributor', 'removeFromDistributor', 'sendSignupEmail'])),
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
            new EventInterceptor(fn() => new CollaboratorActionEvent($authType, $request, $response), $this->event), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}
