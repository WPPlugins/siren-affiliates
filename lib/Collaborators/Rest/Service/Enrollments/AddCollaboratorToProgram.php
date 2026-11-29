<?php

namespace Siren\Collaborators\Rest\Service\Enrollments;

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
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Logger\Enums\LoggerLevel;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Enums\MembershipOutcome;
use Siren\Collaborators\Core\Events\CollaboratorAddedToProgram;
use Siren\Collaborators\Core\Services\CollaboratorJoins;
use Siren\Collaborators\Core\Models\CollaboratorsPrograms;
use Siren\Collaborators\Core\Models\MembershipCause;
use Siren\Collaborators\Core\Models\MembershipPlace;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;

/**
 * POST /collaborator-programs: enrolls a collaborator in a program.
 *
 * Body: `collaboratorId` and `programId`, both records in the caller's
 * organization. Enrolling someone already enrolled changes nothing and still
 * answers 201, so a site can repeat the call safely.
 *
 * The enrollment goes through the membership ledger, which keeps its history
 * with the member who made the call as its cause, or a person with no id
 * when no member is signed in, as for a connected site's token.
 *
 * A new enrollment raises {@see CollaboratorAddedToProgram}, as the dashboard's
 * add-to-program action does, and an active collaborator's raises the
 * joined event, through {@see CollaboratorJoins}. A repeat raises nothing. A
 * failed write is logged at error and answers 500. On Cloud, a connected site may only enroll in a
 * program that runs on its own Property, which the connector middleware checks
 * before this runs.
 */
class AddCollaboratorToProgram implements Controller, HasMiddleware, HasValidations
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected Response $response,
        protected CollaboratorDatastore $collaborators,
        protected ProgramDatastore $programs,
        protected ReferencedRecordsMiddlewareFactory $references,
        protected CollaboratorJoins $joins,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver,
        protected \Siren\Collaborators\Core\Services\MembershipLedger $ledger,
        protected LoggerStrategy $logger,
        protected ?\Siren\Core\Core\Services\CurrentMemberId $member = null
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
            $change = $this->ledger->add($program, [$collaboratorId], $cause);

            // Only the call that wrote the row announces it, as the
            // dashboard's add-to-program action does, so the note on the
            // collaborator and the joined event follow. A repeat found the
            // row there and changed nothing.
            if ($change->outcomeOf($collaboratorId) === MembershipOutcome::Added) {
                $this->joins->announceGained($collaboratorId, [$programId], [], [], cause: $cause);
            }
        } catch (RecordNotFoundException $e) {
            return $this->response->setError('That collaborator or program does not exist.', 404);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e, 'Could not add the collaborator to the program.', [
                'placeType' => $program->type,
                'placeId' => $program->id,
                'collaboratorId' => $collaboratorId,
            ], LoggerLevel::Error);

            return $this->response->setError('Something went wrong while saving the enrollment.', 500);
        }

        return $this->response
            ->setJson(['collaboratorId' => $collaboratorId, 'programId' => $programId])
            ->setStatus(201);
    }

    public function getEndpoint(): string
    {
        return '/collaborator-programs';
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, CollaboratorsPrograms::class),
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
