<?php

namespace Siren\Obligations\Service\Rest;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Middlewares\RecordExistsMiddleware;
use Siren\Vendor\PHPNomad\Framework\Traits\UpdateController;
use Siren\Core\Service\Validations\IdsExist;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interceptors\EventInterceptor;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Datastores\CollaboratorAliases\Interfaces\CollaboratorAliasesDatastore;
use Siren\Collaborators\Service\Middlewares\CollaboratorAliasResolverMiddleware;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Models\Adapters\ObligationAdapter;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Service\Providers\ObligationsServiceConfigurationProvider;
use Siren\Obligations\Service\Rest\Events\ObligationActionEvent;
use Siren\Obligations\Service\Rest\Services\ObligationFromRequestService;
use Siren\Obligations\Core\Services\ObligationStatusBroadcaster;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * PUT endpoint for updating an existing obligation.
 *
 * Endpoint: PUT /obligations/{id}
 *
 * Request body:
 * - collaboratorId: Optional integer - ID of the associated collaborator
 * - status: Optional string - Status of obligation ('pending', 'fulfilled', 'cancelled')
 * - awardType: Optional string - Type of award
 * - value: Optional integer - Value of the obligation
 * - payoutId: Optional integer - ID of associated payout
 *
 * Examples:
 * PUT /obligations/1
 * {
 *   "status": "fulfilled"
 * }
 *
 * Status transitions are broadcast as
 * {@see \Siren\Obligations\Core\Events\ObligationStatusChanged} via
 * {@see ObligationStatusBroadcaster}. The trait's update flow doesn't
 * carry the previous status, so this controller overrides
 * {@see self::getResponse()} to capture the persisted status before the
 * write and ask the broadcaster to fire the transition event after.
 */
class UpdateObligation implements Controller, HasValidations, HasMiddleware, HasInterceptors
{
    use UpdateController;
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected ObligationsServiceConfigurationProvider $endpointBaseConfigProvider;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ObligationFromRequestService $obligationFromRequestService;
    protected EventStrategy $event;
    protected CollaboratorDatastore $collaboratorDatastore;
    protected CollaboratorAliasesDatastore $aliasDatastore;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;
    protected ObligationStatusBroadcaster $broadcaster;

    public function __construct(
        Response                                $response,
        ObligationsServiceConfigurationProvider $config,
        ObligationDatastore                     $datastore,
        ObligationAdapter                       $adapter,
        LoggerStrategy                          $logger,
        AuthPolicyEvaluatorService              $authPolicyEvaluatorService,
        ObligationFromRequestService            $obligationFromRequestService,
        CurrentContextResolverStrategy          $currentContextResolverStrategy,
        EventStrategy                           $eventStrategy,
        CollaboratorDatastore                   $collaboratorDatastore,
        CollaboratorAliasesDatastore            $aliasDatastore,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        ObligationStatusBroadcaster $broadcaster
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->collaboratorDatastore = $collaboratorDatastore;
        $this->event = $eventStrategy;
        $this->obligationFromRequestService = $obligationFromRequestService;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->datastore = $datastore;
        $this->adapter = $adapter;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->aliasDatastore = $aliasDatastore;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
        $this->broadcaster = $broadcaster;
    }

    /**
     * @inheritDoc
     */
    public function getValidations(): array
    {
        return [
            'id' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'collaboratorId' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Integer))
                ->addValidation(fn() => new IdsExist($this->collaboratorDatastore, $this->logger)),
            'status' => (new ValidationSet())
                ->addValidation(fn() => new IsAny(['pending', 'fulfilled', 'cancelled'])),
            'awardType' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::String)),
            'value' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'payoutId' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
        ];
    }

    /** @inheritDoc */
    protected function buildAttributes(Request $request): array
    {
        return $this->obligationFromRequestService->getObligationAttributes($request);
    }

    /** @inheritDoc */
    public function getEndpoint(): string
    {
        return $this->endpointBaseConfigProvider->getEndpointBase() . '/{id}';
    }

    /**
     * Inlines {@see UpdateController::getResponse()} so we can wrap the
     * trait's persistence with a previous-status snapshot and a post-write
     * broadcast. The trait's flow runs the update inline, so a plain
     * post-action interceptor can't see the previous status — by the time
     * it runs the row already holds the new value.
     *
     * @param Request $request
     * @return Response
     */
    public function getResponse(Request $request): Response
    {
        /** @var ObligationDatastore $datastore */
        $datastore = $this->datastore;
        $id = (int) $request->getParam('id');

        // Capture pre-update status. A missing record here is swallowed —
        // the trait's update flow surfaces the canonical 404 below.
        $previousStatus = null;
        try {
            /** @var Obligation $existing */
            $existing = $datastore->find($id);
            $previousStatus = $existing->getStatus();
        } catch (RecordNotFoundException $e) {
            // Let the trait-equivalent flow below produce the canonical 404.
        } catch (DatastoreErrorException $e) {
            // Don't mask the upcoming 500 — leave previousStatus as null.
        }

        // Inline of PHPNomad\Framework\Traits\UpdateController::getResponse()
        // so we can wrap it with the snapshot above and the broadcast below.
        try {
            $attributes = $this->buildAttributes($request);

            // Updating a record when there's nothing to update throws an exception.
            // This ensures that the request continues even if nothing updates.
            if (!empty($attributes)) {
                $datastore->update($request->getParam('id'), $attributes);
            }

            $this->response->setStatus(200);
        } catch (RecordNotFoundException $e) {
            $this->response->setError('No record found with that ID.', 404);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);

            $this->response->setError('Something went wrong when trying to complete the request.', 500);
        }

        // Broadcast the transition only when the update actually succeeded.
        if ($this->response->getStatus() < 400) {
            try {
                /** @var Obligation $updated */
                $updated = $datastore->find($id);
                $this->broadcaster->broadcastIfChanged($id, $updated->getStatus(), $previousStatus);
            } catch (RecordNotFoundException $e) {
                // Record vanished between update and read — nothing to broadcast.
            } catch (DatastoreErrorException $e) {
                // Don't mask the response — skip the broadcast.
            }
        }

        return $this->response;
    }

    /** @inheritDoc */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Obligation::class),
            new RecordExistsMiddleware($this->datastore, 'id'),
            new CollaboratorAliasResolverMiddleware($this->aliasDatastore),
            new ValidationMiddleware($this),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new EventInterceptor(fn() => new ObligationActionEvent(ActionTypes::Update, $request, $response), $this->event),
            $this->responseNormalizerInterceptor,
            $this->opportunityIdResponseInterceptor,
        ];
    }
}
