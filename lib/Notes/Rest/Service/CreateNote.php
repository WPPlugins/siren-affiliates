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
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Notes\Core\Exceptions\HandwrittenNoteRejected;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Support\HandwrittenNote;
use Siren\Notes\Core\Support\NoteSourceTypes;
use Siren\Notes\Service\Providers\NotesServiceConfigurationProvider;
use Siren\Notes\Service\Services\HandwrittenNoteService;
use Siren\Notes\Service\Support\ActingMember;

/**
 * Writes a note by hand on a record.
 *
 * Endpoint: POST /notes
 *
 * Params:
 * - sourceType, sourceId: The record the note is written on.
 * - body: What the member wrote, with up to {@see HandwrittenNote::MAX_LINKS}
 *   other records named as `{type:id}`.
 *
 * The note links the record, every record the body names, and the signed-in
 * member as its author. Every record must exist in the caller's organization
 * and be one the caller may read. Nothing is sent to anyone.
 *
 * @see HandwrittenNoteService
 */
class CreateNote implements Controller, HasMiddleware, HasValidations, RunsInUnitOfWork
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected NotesServiceConfigurationProvider $config,
        protected Response $response,
        protected HandwrittenNoteService $service,
        protected ActingMember $member,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $author = $this->member->current();

        if ($author === null) {
            $this->response->setError('Sign in to write a note.', 401);

            return $this->response;
        }

        try {
            $note = $this->service->write(
                (string) $request->getParam('body'),
                (string) $request->getParam('sourceType'),
                (int) $request->getParam('sourceId'),
                $author['id']
            );
        } catch (HandwrittenNoteRejected $e) {
            $this->response->setError($e->getMessage(), $e->getStatus());

            return $this->response;
        } catch (DatastoreErrorException $e) {
            $this->response->setError('Something went wrong when saving the note', 500);

            return $this->response;
        }

        $this->response->setJson(['id' => $note->getId(), 'body' => $note->getBody()])->setStatus(201);

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase();
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Note::class),
            new ValidationMiddleware($this),
        ];
    }

    public function getValidations(): array
    {
        return [
            'sourceType' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsAny(NoteSourceTypes::FEEDS)),
            'sourceId' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'body' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsType(BasicTypes::String)),
        ];
    }
}
