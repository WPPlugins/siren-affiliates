<?php

namespace Siren\Programs\Rest\Service;

use Siren\Programs\Core\Services\MoneyFlips;
use Siren\Core\Core\Exceptions\DeletionBlockedException;
use Siren\Core\Core\Services\CurrentMemberId;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Middlewares\RecordExistsMiddleware;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Exceptions\RestException;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interceptors\EventInterceptor;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Exceptions\ProgramNotReadyException;
use Siren\Programs\Core\Exceptions\ProgramSaveBusyException;
use Siren\Programs\Core\Exceptions\ProgramStatusNotAllowedException;
use Siren\Programs\Core\Interfaces\ProgramSaveLock;
use Siren\Programs\Core\Models\Adapters\ProgramAdapter;
use Siren\Programs\Core\Models\Program;
use Siren\Programs\Core\Models\ProgramSave;
use Siren\Programs\Core\Models\ProgramSaveOutcome;
use Siren\Programs\Service\Services\ProgramSaveService;
use Siren\Core\Support\LoggableThrowable;
use Siren\Programs\Rest\Service\Providers\ProgramsServiceConfigurationProvider;
use Siren\Programs\Service\Rest\Events\ProgramActionEvent;
use Siren\Programs\Service\Services\ProgramStatusGuard;
use Siren\Programs\Service\Services\ProgramStatusWriter;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Opportunities\Service\Interceptors\OpportunityIdResponseInterceptor;

/**
 * DELETE endpoint for deleting a program.
 *
 * Endpoint: DELETE /programs/{id}
 *
 * Behavior:
 * - First DELETE on a record: Soft delete (sets status to 'deleted'), returns the updated record with 200
 * - Second DELETE on an already soft-deleted record: Permanent delete, returns 204 No Content
 *
 * This two-stage delete allows users to recover soft-deleted records while still
 * providing a way to permanently remove data when needed.
 *
 * getResponse() runs inside ProgramSaveLock::run() for the program, outside
 * any unit of work, and answers ProgramSaveBusyException with 409 and context
 * `['type' => 'PROGRAM_BUSY']`. Inside the lock:
 *
 * - The first DELETE moves the program to the trash through
 *   ProgramSaveService, as a status-only save of `deleted` that holds no
 *   group. The service asks ProgramStatusGuard about `['status' => 'deleted']`
 *   and moves the program through ProgramStatusWriter::write() with the read,
 *   so the trash keeps the `notYetLive` mark of a draft and it comes back
 *   from the trash as a draft. Its take of the program is re-entrant inside
 *   the route's, so the read that picked the trash and the read back stay in
 *   one take. A status that moved after the guard read it is answered 409
 *   with context `['type' => 'PROGRAM_STATUS_CHANGED']`. After the write the
 *   service raises ProgramStatusChanged with the read's status as the
 *   previous one and the read's everLive() as `wentLive`, so a draft moved to
 *   the trash sends no `program.status_changed`. A guard that can't read is
 *   answered with an untyped 500, and a status listener that fails is logged
 *   and answered the same, with the program left in the trash.
 * - The second DELETE removes the program with ProgramDatastore::delete(),
 *   which reads the mark for ProgramDeleted::wentLive() first. The read that
 *   picks the purge may be the copy this request cached before the lock, so
 *   the route first asks ProgramStatusWriter::stillHolds() whether the
 *   database still holds the program in the trash. A program another request
 *   restored meanwhile is not deleted, and the route answers 409 with context
 *   `['type' => 'PROGRAM_STATUS_CHANGED']`.
 *
 * It takes ProgramSaveLock, ProgramStatusGuard and ProgramStatusWriter as
 * constructor dependencies, and builds ProgramSaveService from them.
 *
 * @see \Siren\Programs\Rest\Service\UpdateProgram Similar update pattern
 * @see \Siren\Programs\Rest\Service\ProgramBulkAction For bulk delete operations
 */
class DeleteProgram implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected ProgramsServiceConfigurationProvider $endpointBaseConfigProvider;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ProgramDatastore $datastore;
    protected ProgramAdapter $adapter;
    protected EventStrategy $event;
    protected Response $response;
    protected LoggerStrategy $logger;
    protected ResponseNormalizerInterceptor $responseNormalizerInterceptor;
    protected OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor;

    public function __construct(
        Response                             $response,
        ProgramsServiceConfigurationProvider $config,
        ProgramDatastore                     $datastore,
        ProgramAdapter                       $adapter,
        LoggerStrategy                       $logger,
        EventStrategy                        $event,
        AuthPolicyEvaluatorService           $authPolicyEvaluatorService,
        CurrentContextResolverStrategy       $currentContextResolverStrategy,
        ResponseNormalizerInterceptor $responseNormalizerInterceptor,
        OpportunityIdResponseInterceptor $opportunityIdResponseInterceptor,
        protected ProgramSaveLock $lock,
        protected ProgramStatusGuard $guard,
        protected ProgramStatusWriter $statusWriter,
        protected ?CurrentMemberId $member = null,
        protected ?MoneyFlips $flips = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->event = $event;
        $this->response = $response;
        $this->endpointBaseConfigProvider = $config;
        $this->datastore = $datastore;
        $this->adapter = $adapter;
        $this->logger = $logger;
        $this->currentContextResolver = $currentContextResolverStrategy;
        $this->responseNormalizerInterceptor = $responseNormalizerInterceptor;
        $this->opportunityIdResponseInterceptor = $opportunityIdResponseInterceptor;
    }

    /**
     * Deletes a program using two-stage delete behavior.
     *
     * If the program's status is not 'deleted', performs a soft delete by setting
     * status to 'deleted' and returns the updated record with 200 OK.
     *
     * If the program's status is already 'deleted', performs a permanent delete
     * removing the record from the database and returns 204 No Content.
     *
     * @param Request $request The HTTP request containing the 'id' parameter
     * @return Response Response with status 200 (soft delete), 204 (permanent delete), or error status on failure
     */
    public function getResponse(Request $request): Response
    {
        $id = (int) $request->getParam('id');

        try {
            return $this->lock->run($id, fn(): Response => $this->delete($id));
        } catch (ProgramSaveBusyException $e) {
            // The exception carries the type the editor reads. The response says the same in words.
            $this->response->setError('Another save of this program is still running. Reload the program and try again.', 409);

            throw new RestException('Another save of this program is still running. Reload the program and try again.', ['type' => 'PROGRAM_BUSY'], 409);
        } catch (DatastoreErrorException $e) {
            // The lock row could not be read or written, so nothing was deleted.
            $this->logger->logException($e, sprintf('Could not read the save lock of program %d: %s', $id, $e->getMessage()), ['programId' => $id]);

            throw new RestException('The program could not be locked, so nothing was deleted.', ['type' => 'PROGRAM_LOCK_UNREADABLE'], 500);
        }
    }

    /**
     * The delete itself, while the program is held.
     *
     * @throws RestException When the move to the trash is not allowed, or the program's status changed after the guard read it.
     */
    protected function delete(int $id): Response
    {
        try {
            /** @var Program $program */
            $program = $this->datastore->find($id);

            if ($program->getStatus() === 'deleted') {
                // This request read the program before the lock, and a restore may have committed since. Purge only a program still in the trash.
                if (!$this->statusWriter->stillHolds($id, 'deleted')) {
                    throw new RestException('The program changed while this delete was running. Reload it and try again.', ['type' => 'PROGRAM_STATUS_CHANGED'], 409);
                }

                $this->datastore->delete($id);
                $this->response->setStatus(204);
            } else {
                // Soft delete, through the service, which writes with the guard's read so the trash keeps a draft's mark.
                $outcome = $this->saves()->save(
                    ProgramSave::of($id, 'deleted', ['status' => 'deleted'])->holdingNoGroup()->byActor($this->member?->get())
                );

                if ($this->answered($outcome)) {
                    $program = $this->datastore->find($id);
                    $this->response->setJson($this->adapter->toArray($program))->setStatus(200);
                }
            }
        } catch (RecordNotFoundException $e) {
            $this->response->setError('No record found with that ID.', 404);
        } catch (DeletionBlockedException $e) {
            // Money is still owed through this record. Say what is in the way.
            $this->response->setError($e->getMessage(), 409);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            $this->response->setError('Something went wrong when trying to delete the program.', 500);
        }

        return $this->response;
    }

    /**
     * The service for the first DELETE, built from what the route holds. Its
     * take of the program is re-entrant inside the route's, so the read that
     * picked the trash and the read back stay inside one take.
     */
    protected function saves(): ProgramSaveService
    {
        return new ProgramSaveService(
            $this->guard,
            $this->statusWriter,
            $this->logger,
            $this->lock,
            null,
            null,
            null,
            $this->event,
            null,
            $this->flips
        );
    }

    /**
     * Answers a first DELETE that did not go through, as the editor redesign
     * note's outcome table gives it.
     *
     * @return bool True when the program is in the trash and the answer is still to be written.
     * @throws RestException For every typed refusal.
     */
    protected function answered(ProgramSaveOutcome $outcome): bool
    {
        switch ($outcome->getKind()) {
            case ProgramSaveOutcome::SAVED:
                return true;
            case ProgramSaveOutcome::STATUS_NOT_ALLOWED:
                throw new RestException(\esc_html(ProgramStatusNotAllowedException::sentence($outcome->getFrom(), (string) $outcome->getTo())), ['type' => 'STATUS_NOT_ALLOWED', 'from' => $outcome->getFrom(), 'to' => $outcome->getTo()], 422); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            case ProgramSaveOutcome::PROGRAM_NOT_READY:
                throw new RestException(\esc_html((new ProgramNotReadyException($outcome->getMissing()))->getMessage()), ['type' => 'PROGRAM_NOT_READY', 'missing' => $outcome->getMissing()], 422); /* phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the message is escaped. The rest is a previous exception, a code or context data, never echoed as HTML. */
            case ProgramSaveOutcome::MISSING:
                $this->response->setError('No record found with that ID.', 404);

                return false;
            case ProgramSaveOutcome::PROGRAM_READINESS_UNREADABLE:
                // The guard logged what it could not read.
                $this->response->setError('Something went wrong when trying to delete the program.', 500);

                return false;
            case ProgramSaveOutcome::STATUS_REPORT_FAILED:
                // The program stays in the trash. A failed status listener is answered as a failed write is.
                $failure = $outcome->getFailure();
                if ($failure !== null) {
                    $this->logger->logException(LoggableThrowable::exception($failure));
                }
                $this->response->setError('Something went wrong when trying to delete the program.', 500);

                return false;
            case ProgramSaveOutcome::PROGRAM_BUSY:
                $this->response->setError('Another save of this program is still running. Reload the program and try again.', 409);

                throw new RestException('Another save of this program is still running. Reload the program and try again.', ['type' => 'PROGRAM_BUSY'], 409);
            case ProgramSaveOutcome::PROGRAM_LOCK_UNREADABLE:
                throw new RestException('The program could not be locked, so nothing was deleted.', ['type' => 'PROGRAM_LOCK_UNREADABLE'], 500);
            default:
                // PROGRAM_STATUS_CHANGED, and the kinds a trash that holds no group and has no writes never gets.
                throw new RestException('The program changed while this delete was running. Reload it and try again.', ['type' => 'PROGRAM_STATUS_CHANGED'], 409);
        }
    }

    /**
     * @inheritDoc
     */
    public function getMethod(): string
    {
        return Method::Delete;
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return $this->endpointBaseConfigProvider->getEndpointBase() . '/{id}';
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Delete, Program::class),
            new ValidationMiddleware($this),
            new RecordExistsMiddleware($this->datastore, 'id'),
        ];
    }

    /**
     * Returns validation rules for the delete endpoint request parameters.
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

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new EventInterceptor(fn() => new ProgramActionEvent(ActionTypes::Delete, $request, $response), $this->event), $this->responseNormalizerInterceptor, $this->opportunityIdResponseInterceptor
        ];
    }
}
