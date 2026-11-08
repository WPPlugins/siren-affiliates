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
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorDatastore;
use Siren\Collaborators\Core\Events\CollaboratorRemovedFromProgram;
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
        protected ?CurrentMemberId $member = null
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $collaboratorId = (int) $request->getParam('collaboratorId');
        $programId = (int) $request->getParam('programId');

        try {
            $enrolled = $this->enrollments->countWhere([
                ['type' => 'AND', 'clauses' => [
                    ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
                    ['column' => 'programId', 'operator' => '=', 'value' => $programId],
                ]],
            ]) > 0;

            /** @phpstan-ignore argument.type (deleteWhere's vendor docblock types the conditions as array{string, string}; it takes a list of clauses, which it wraps in one AND group) */
            $this->enrollments->deleteWhere([
                ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
                ['column' => 'programId', 'operator' => '=', 'value' => $programId],
            ]);

            // The same event the dashboard's remove-from-program action raises.
            if ($enrolled) {
                $this->event->broadcast(new CollaboratorRemovedFromProgram($collaboratorId, $programId, $this->member?->get()));
            }
        } catch (DatastoreErrorException $e) {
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
