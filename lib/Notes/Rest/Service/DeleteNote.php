<?php

namespace Siren\Notes\Rest\Service;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastore;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Exceptions\HandwrittenNoteRejected;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Services\NoteSourceReadScope;
use Siren\Notes\Rest\Service\Concerns\LoadsHandwrittenNote;
use Siren\Notes\Service\Providers\NotesServiceConfigurationProvider;
use Siren\Notes\Service\Services\HandwrittenNoteAccess;
use Siren\Notes\Service\Services\HandwrittenNoteService;
use Siren\Notes\Service\Support\ActingMember;

/**
 * Deletes a handwritten note.
 *
 * Endpoint: DELETE /notes/{id}
 *
 * The author deletes their own note, and an admin deletes any. The deletion
 * leaves a note in the same feeds that says a handwritten note was deleted and
 * by whom, without its text. The text and its history stay stored behind that
 * note, for admins and platform managers to read ({@see GetNoteHistory}).
 *
 * @see HandwrittenNoteService::delete()
 */
class DeleteNote implements Controller, HasMiddleware, HasValidations, RunsInUnitOfWork
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use LoadsHandwrittenNote;

    public function __construct(
        protected NotesServiceConfigurationProvider $config,
        protected Response $response,
        NoteDatastore $datastore,
        NoteSourceDatastore $noteSources,
        NoteSourceReadScope $readScope,
        protected HandwrittenNoteService $service,
        protected HandwrittenNoteAccess $access,
        protected ActingMember $member,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->datastore = $datastore;
        $this->noteSources = $noteSources;
        $this->readScope = $readScope;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        try {
            $note = $this->loadHandwrittenNote((int) $request->getParam('id'));

            if ($note === null) {
                $this->response->setError('Not found.', 404);

                return $this->response;
            }

            if (!$this->access->mayDelete($note, $request)) {
                $this->response->setError('Only the author or an admin can delete a note.', 403);

                return $this->response;
            }

            $this->service->delete($note, $this->member->current()['id'] ?? null);
        } catch (HandwrittenNoteRejected $e) {
            $this->response->setError($e->getMessage(), $e->getStatus());

            return $this->response;
        } catch (DatastoreErrorException $e) {
            $this->response->setError('Something went wrong when deleting the note', 500);

            return $this->response;
        }

        $this->response->setJson(['id' => $note->getId()])->setStatus(200);

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Delete;
    }

    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/{id}';
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Delete, Note::class),
            new ValidationMiddleware($this),
        ];
    }

    public function getValidations(): array
    {
        return [
            'id' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsType(BasicTypes::Integer)),
        ];
    }
}
