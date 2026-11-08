<?php

namespace Siren\Notes\Rest\Service;

use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Http\Enums\Method;
use Siren\Vendor\PHPNomad\Http\Interfaces\Request;
use Siren\Vendor\PHPNomad\Http\Interfaces\Response;
use Siren\Vendor\PHPNomad\Rest\Enums\BasicTypes;
use Siren\Vendor\PHPNomad\Rest\Factories\ValidationSet;
use Siren\Vendor\PHPNomad\Rest\Interfaces\Controller;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasInterceptors;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Core\Service\Interceptors\ListResponseWrapperInterceptor;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Core\Service\Middlewares\PageSizeMiddleware;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastore;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Services\NoteSourceReadScope;
use Siren\Notes\Core\Support\HandwrittenNote;
use Siren\Notes\Service\Providers\NotesServiceConfigurationProvider;
use Siren\Notes\Service\Services\HandwrittenNoteAccess;
use Siren\Notes\Service\Services\NoteHistory;

/**
 * What a handwritten note has said, newest first.
 *
 * Endpoint: GET /notes/{id}/history
 *
 * Optional query parameters:
 * - number: Versions per page (default 50, at most 100)
 * - offset: Pagination offset (default 0)
 *
 * Whoever may read the note reads its history, by the rule the feeds use. A
 * note that is not handwritten, is in another organization, or links a record
 * the caller may not read is not found.
 *
 * `{id}` can also be the line a deleted note left in the activity. Its history
 * is what the deleted note said, and only a member who may read deleted text
 * reads it ({@see HandwrittenNoteAccess::mayReadDeleted()}). Anyone else is
 * refused with 403 and sees only the line.
 *
 * @see NoteHistory
 */
class GetNoteHistory implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    private const DEFAULT_NUMBER = 50;

    private const MAX_NUMBER = 100;

    public function __construct(
        protected NotesServiceConfigurationProvider $config,
        protected Response $response,
        protected NoteDatastore $datastore,
        protected NoteSourceDatastore $noteSources,
        protected NoteSourceReadScope $readScope,
        protected NoteHistory $history,
        protected HandwrittenNoteAccess $access,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        try {
            $note = $this->load((int) $request->getParam('id'));

            if ($note === null) {
                $this->response->setError('Not found.', 404);

                return $this->response;
            }

            if (!HandwrittenNote::is($note) && !$this->access->mayReadDeleted($request->getUser())) {
                $this->response->setError(HandwrittenNoteAccess::REFUSED_DELETED, 403);

                return $this->response;
            }

            $number = (int) ($request->getParam('number') ?? self::DEFAULT_NUMBER);
            $number = $number <= 0 || $number > self::MAX_NUMBER ? self::DEFAULT_NUMBER : $number;
            $page = $this->history->page($note, $number, max(0, (int) ($request->getParam('offset') ?? 0)));
        } catch (DatastoreErrorException $e) {
            $this->response->setError('Something went wrong when reading the note\'s history', 500);

            return $this->response;
        }

        $this->response->setHeader('x-siren-estimated-count', (string) $page['total']);
        $this->response->setHeader('Access-Control-Expose-Headers', 'x-siren-estimated-count');
        $this->response->setJson($page['versions'])->setStatus(200);

        return $this->response;
    }

    /**
     * The handwritten note or the line a deleted one left, or null when there
     * is neither or the caller may not read it.
     *
     * @throws DatastoreErrorException
     */
    private function load(int $id): ?Note
    {
        try {
            /** @var Note $note */
            $note = $this->datastore->find($id);
        } catch (RecordNotFoundException $e) {
            return null;
        }

        if (!HandwrittenNote::is($note) && !HandwrittenNote::isDeletionLine($note)) {
            return null;
        }

        return in_array($note->getId(), $this->readScope->hiddenNoteIds($this->noteSources), true) ? null : $note;
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/{id}/history';
    }

    public function getMiddleware(Request $request): array
    {
        return [
            new PageSizeMiddleware(self::DEFAULT_NUMBER, self::MAX_NUMBER),
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Note::class),
            new ValidationMiddleware($this),
        ];
    }

    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new ListResponseWrapperInterceptor(),
            new ResponseNormalizerInterceptor(),
        ];
    }

    public function getValidations(): array
    {
        return [
            'id' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'number' => (new ValidationSet())->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'offset' => (new ValidationSet())->addValidation(fn() => new IsType(BasicTypes::Integer)),
        ];
    }
}
