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

/**
 * Changes a handwritten note.
 *
 * Endpoint: PUT /notes/{id}
 *
 * Params:
 * - body: The new text. Records it names are linked, and records it no longer
 *   names are unlinked. The record the note was written on stays.
 *
 * Only the author edits a note, at any time. The note keeps its author and
 * date, shows that it was changed, and keeps the text it had
 * ({@see GetNoteHistory}), so an edit is never silent.
 *
 * @see HandwrittenNoteService::edit()
 */
class UpdateNote implements Controller, HasMiddleware, HasValidations, RunsInUnitOfWork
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

            $refusal = $this->access->editRefusal($note);

            if ($refusal !== null) {
                $this->response->setError($refusal, 403);

                return $this->response;
            }

            $revision = $request->getParam('revision');
            $edited = $this->service->edit($note, (string) $request->getParam('body'), is_string($revision) ? $revision : null);
        } catch (HandwrittenNoteRejected $e) {
            $this->response->setError($e->getMessage(), $e->getStatus());

            return $this->response;
        } catch (DatastoreErrorException $e) {
            $this->response->setError('Something went wrong when saving the note', 500);

            return $this->response;
        }

        $this->response->setJson(['id' => $edited->getId(), 'body' => $edited->getBody()])->setStatus(200);

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Put;
    }

    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/{id}';
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Note::class),
            new ValidationMiddleware($this),
        ];
    }

    public function getValidations(): array
    {
        return [
            'id' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'body' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsType(BasicTypes::String)),
            'revision' => (new ValidationSet())->addValidation(fn() => new IsType(BasicTypes::String)),
        ];
    }
}
