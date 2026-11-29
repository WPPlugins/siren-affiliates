<?php

namespace Siren\Collaborators\Rest\Service\Enrollments;

use Siren\Core\Core\Services\CurrentMemberId;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Validations\Core\IsWholeNumber;
use Siren\Validations\Core\Limits;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Enums\LoggerLevel;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorRemovedFromProgram;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipPlace;
use Siren\Collaborators\Core\Interfaces\CollaboratorsProgramsDatastore;
use Siren\Collaborators\Core\Models\CollaboratorsPrograms;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;

/**
 * DELETE /collaborator-programs?collaboratorId=...&programId=...: ends one
 * enrollment.
 *
 * Both ids are required and must be records in the caller's organization.
 * Removing an enrollment that does not exist is not an error.
 *
 * The removal goes through the membership ledger, with the signed-in member
 * as the cause, so the history records who removed it. It takes out the
 * direct enrollment even when a collaborator group also gives the program.
 * The leave announcer raises {@see CollaboratorRemovedFromProgram}, the event
 * the dashboard's remove-from-program action raises, and tells the
 * collaborator they left, only when a row was removed. A failed write or
 * announcement is logged at error and answers 500. A program deleted after
 * the record check holds no enrollment, so the ledger's not-found answers
 * as main did, with nothing logged or announced.
 *
 * Answers 200 with `{"deleted": true}`.
 */
class RemoveCollaboratorFromProgram implements Controller, HasMiddleware, HasValidations
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected Response $response,
        protected CollaboratorsProgramsDatastore $enrollments,
        protected CollaboratorDatastore $collaborators,
        protected ProgramDatastore $programs,
        protected ReferencedRecordsMiddlewareFactory $references,
        protected EventStrategy $event,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver,
        protected \Siren\Collaborators\Core\Services\MembershipLedger $ledger,
        protected \Siren\Collaborators\Core\Interfaces\LeaveAnnouncer $leaves,
        protected LoggerStrategy $logger,
        protected ?CurrentMemberId $member = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $collaboratorId = (int) $request->getParam('collaboratorId');
        $programId = (int) $request->getParam('programId');

        $program = MembershipPlace::program($programId);

        try {
            $cause = MembershipCause::person($this->member?->get());

            try {
                $change = $this->ledger->remove($program, [$collaboratorId], $cause);
            } catch (RecordNotFoundException $e) {
                // The program was deleted after the record check, so there is no enrollment to end.
                return $this->response->setJson(['deleted' => true])->setStatus(200);
            }

            $this->leaves->announceChanges([$change], $cause);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'Could not remove the collaborator from the program.', [
                'placeType' => $program->type,
                'placeId' => $program->id,
                'collaboratorId' => $collaboratorId,
            ], LoggerLevel::Error);

            return $this->response->setError('Something went wrong while removing the enrollment.', 500);
        }

        return $this->response->setJson(['deleted' => true])->setStatus(200);
    }

    public function getEndpoint(): string
    {
        return '/collaborator-programs';
    }

    public function getMethod(): string
    {
        return Method::Delete;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Delete, CollaboratorsPrograms::class),
            // Before the record check, so a list or other non-number never
            // reaches a cast that turns [2] into 1.
            new ValidationMiddleware($this),
            $this->references->forSubject(
                CollaboratorsPrograms::class,
                ['collaboratorId' => $this->collaborators, 'programId' => $this->programs],
                ['collaboratorId', 'programId']
            ),
        ];
    }

    public function getValidations(): array
    {
        return [
            'collaboratorId' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsWholeNumber(1, Limits::MAX_SAFE_INTEGER)),
            'programId' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsWholeNumber(1, Limits::MAX_SAFE_INTEGER)),
        ];
    }
}
