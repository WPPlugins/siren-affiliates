<?php

namespace Siren\Notes\Rest\Service;

use Siren\Core\Service\Middlewares\PageSizeMiddleware;
use Siren\Vendor\PHPNomad\Auth\Enums\ActionTypes;
use Siren\Vendor\PHPNomad\Auth\Interfaces\CurrentContextResolverStrategy;
use Siren\Vendor\PHPNomad\Auth\Services\AuthPolicyEvaluatorService;
use Siren\Vendor\PHPNomad\Auth\Traits\CanCreateAuthMiddlewareFromCurrentContext;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Framework\Middlewares\FieldResolverMiddleware;
use Siren\Vendor\PHPNomad\Framework\Traits\CanGetResolvedFields;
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
use Siren\Vendor\PHPNomad\Rest\Validations\IsAny;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Core\Service\Interceptors\ListResponseWrapperInterceptor;
use Siren\Core\Service\Interceptors\ResponseNormalizerInterceptor;
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastore;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Events\NoteResolverRegistryInitiated;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Support\NoteSourceTypes;
use Siren\Notes\Core\Services\NoteFeeds;
use Siren\Notes\Core\Services\NoteSearchService;
use Siren\Notes\Core\Services\NoteSourceReadScope;
use Siren\Notes\Service\Providers\NotesServiceConfigurationProvider;
use Siren\Notes\Service\Registries\NoteFieldResolverRegistry;

/**
 * GET endpoint for retrieving notes associated with a specific source entity.
 *
 * Endpoint: GET /notes
 *
 * Required query parameters:
 * - sourceType: The type of entity to fetch notes for (e.g. 'collaborator', 'obligation')
 * - sourceId: The ID of the entity to fetch notes for
 *
 * Optional query parameters:
 * - number: Results per page (default 20)
 * - offset: Pagination offset (default 0)
 * - order: Sort direction (default 'DESC')
 * - fields: Comma-separated list of fields to include in response
 *
 * Available fields:
 * - Core: id, content, creationSource, creationSourceId, dateCreated
 *   (`dateCreated` carries its UTC offset, as every other list's dates do)
 * - Extended: renderedContent, sourceData, sources
 *
 * A type can limit which of its records a request reads the feed of
 * ({@see NoteSourceReadScope}). A record outside that limit answers 404, and
 * the zoomed-out feed lists only notes linked to a record inside it. Types
 * that set no limit, which is every type but Properties, coupons,
 * application forms and notifications, read as before.
 *
 * A note holds no personal data. The member a note names is linked as a
 * record, and the address is read for the whole page of notes when it is shown
 * ({@see \Siren\Notes\Service\Listeners\RegisterExtendedNoteResolvers}).
 *
 * A zoomed-out feed also lists the notes of any type a module joins to it
 * ({@see NoteFeeds}). In Siren Cloud that is how notes about the whole
 * organization, such as a rename or a new store, show in "Activity for all
 * programs". A single record's feed lists only that record's notes.
 *
 * @see \Siren\Notes\Core\Datastores\Note\NoteDatastore::getNotesForSource()
 */
class GetNotesForSource implements Controller, HasMiddleware, HasValidations, HasInterceptors
{
    use CanCreateAuthMiddlewareFromCurrentContext;
    use CanGetResolvedFields;

    protected const DEFAULT_FIELDS = [
        'id',
        'renderedContent',
        'creationSource',
        'dateCreated',
    ];

    protected EventStrategy $event;
    protected NotesServiceConfigurationProvider $config;
    protected Response $response;
    protected NoteDatastore $datastore;
    protected NoteSearchService $searchService;
    protected CurrentContextResolverStrategy $currentContextResolver;
    protected ?NoteResolverRegistryInitiated $resolversInitiated = null;

    public function __construct(
        EventStrategy                    $event,
        NotesServiceConfigurationProvider $config,
        Response                         $response,
        NoteDatastore                    $datastore,
        NoteSearchService                $searchService,
        NoteFieldResolverRegistry        $fieldResolverRegistry,
        AuthPolicyEvaluatorService       $authPolicyEvaluatorService,
        CurrentContextResolverStrategy   $currentContextResolver,
        protected ?NoteSourceReadScope   $readScope = null,
        protected ?NoteSourceDatastore   $noteSources = null,
        protected ?NoteFeeds             $feeds = null
    ) {
        $this->event = $event;
        $this->config = $config;
        $this->response = $response;
        $this->datastore = $datastore;
        $this->searchService = $searchService;
        $this->fieldResolverRegistry = $fieldResolverRegistry;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    /**
     * Retrieves notes for the specified source entity with field resolution.
     *
     * @param Request $request The HTTP request containing sourceType, sourceId, and optional params
     * @return Response Response with list of notes or error
     */
    public function getResponse(Request $request): Response
    {
        try {
            $sourceType = $request->getParam('sourceType');
            $rawSourceId = $request->getParam('sourceId');
            // No sourceId means "zoomed out" — every note linked to any
            // entity of this sourceType. Supports list-screen drawers.
            $sourceId = $rawSourceId === null || $rawSourceId === '' ? null : (int) $rawSourceId;
            $limit = (int) ($request->getParam('number') ?? 20);
            $offset = (int) ($request->getParam('offset') ?? 0);
            $order = strtoupper((string) ($request->getParam('order') ?? 'DESC'));

            // Guard against unbounded queries — records with thousands of notes
            // must paginate, not load everything.
            if ($limit <= 0 || $limit > 100) {
                $limit = 20;
            }

            $search = (string) ($request->getParam('search') ?? '');
            $from = $request->getParam('from');
            $to = $request->getParam('to');
            $from = is_string($from) && $from !== '' ? $from : null;
            $to = is_string($to) && $to !== '' ? $to : null;

            // Run free-text search via registered per-domain searchers; an
            // empty result from a non-empty query means "no matches" which we
            // represent as an empty array so pagination stops cleanly.
            $matchingIds = null;
            if (trim($search) !== '') {
                $matchingIds = $this->searchService->searchNoteIds($search);
                if (empty($matchingIds)) {
                    $this->response->setHeader('x-siren-estimated-count', '0');
                    $this->response->setHeader('Access-Control-Expose-Headers', 'x-siren-estimated-count');
                    $this->response->setJson([])->setStatus(200);
                    return $this->response;
                }
            }

            // A member limited to some records of this type reads only their feeds.
            $readable = $this->readScope?->readableIds((string) $sourceType);

            if ($readable !== null) {
                if ($sourceId !== null && !in_array($sourceId, $readable, true)) {
                    $this->response->setError('Not found.', 404);
                    return $this->response;
                }

                if ($sourceId === null) {
                    $reachable = $readable === [] || $this->noteSources === null
                        ? []
                        : array_map('intval', $this->noteSources->getNoteIdsForSources($readable, (string) $sourceType));
                    $reachable = array_values(array_unique([...$reachable, ...$this->joinedNoteIds((string) $sourceType)]));
                    $matchingIds = $matchingIds === null
                        ? $reachable
                        : array_values(array_intersect(array_map('intval', $matchingIds), $reachable));

                    if ($matchingIds === []) {
                        $this->response->setHeader('x-siren-estimated-count', '0');
                        $this->response->setHeader('Access-Control-Expose-Headers', 'x-siren-estimated-count');
                        $this->response->setJson([])->setStatus(200);
                        return $this->response;
                    }
                }
            }

            // A note linked to a record the member cannot read, such as a
            // Property outside their grants, is left out of every feed.
            $hidden = $this->readScope !== null && $this->noteSources !== null
                ? $this->readScope->hiddenNoteIds($this->noteSources)
                : [];

            if ($hidden !== []) {
                $visible = $matchingIds ?? ($sourceId === null
                    ? array_values(array_unique([
                        ...array_map('intval', $this->noteSources->getNoteIdsForType((string) $sourceType)),
                        ...$this->joinedNoteIds((string) $sourceType),
                    ]))
                    : $this->noteSources->getNoteIdsFromSource($sourceId, (string) $sourceType));
                $matchingIds = array_values(array_diff(array_map('intval', $visible), $hidden));

                if ($matchingIds === []) {
                    $this->response->setHeader('x-siren-estimated-count', '0');
                    $this->response->setHeader('Access-Control-Expose-Headers', 'x-siren-estimated-count');
                    $this->response->setJson([])->setStatus(200);
                    return $this->response;
                }
            }

            $total = $this->datastore->countNotesForSource($sourceId, $sourceType, $matchingIds, $from, $to);

            /** @var Note[] $notes */
            $notes = $this->datastore->getNotesForSource(
                $sourceId,
                $sourceType,
                $limit,
                $offset,
                $order,
                $matchingIds,
                $from,
                $to
            );

            // Tell the resolvers which notes this page shows, so a member a
            // note links is read for the whole page at once.
            $this->resolversInitiated?->page->set(array_values($notes));

            $fieldsParam = $request->getParam('fields');
            $fields = $fieldsParam
                ? (is_array($fieldsParam) ? $fieldsParam : explode(',', $fieldsParam))
                : self::DEFAULT_FIELDS;

            $results = $this->getResolvedFields($fields, $notes);

            $this->response->setHeader('x-siren-estimated-count', (string) $total);
            $this->response->setHeader('Access-Control-Expose-Headers', 'x-siren-estimated-count');
            $this->response->setJson($results)->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->response->setError('Something went wrong when fetching notes', 500);
        }

        return $this->response;
    }

    /**
     * The notes of the types joined to a type's zoomed-out feed, not counting
     * the type's own.
     *
     * @return list<int>
     */
    protected function joinedNoteIds(string $sourceType): array
    {
        if ($this->feeds === null || $this->noteSources === null) {
            return [];
        }

        $joined = array_values(array_diff($this->feeds->typesFor($sourceType), [$sourceType]));

        return $joined === [] ? [] : array_values(array_map('intval', $this->noteSources->getNoteIdsForTypes($joined)));
    }

    /**
     * @inheritDoc
     */
    public function getMethod(): string
    {
        return Method::Get;
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase();
    }

    /**
     * @inheritDoc
     */
    public function getMiddleware(Request $request): array
    {
        $this->resolversInitiated = new NoteResolverRegistryInitiated($this->fieldResolverRegistry);
        $this->event->broadcast($this->resolversInitiated);

        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Note::class),
            new ValidationMiddleware($this),
            new FieldResolverMiddleware($this->fieldResolverRegistry),
            new PageSizeMiddleware(20, 100),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getInterceptors(Request $request, Response $response): array
    {
        return [
            new ListResponseWrapperInterceptor(),
            new ResponseNormalizerInterceptor(),
        ];
    }

    /**
     * Validates required sourceType and sourceId parameters.
     *
     * @return array<string, ValidationSet>
     */
    public function getValidations(): array
    {
        return [
            'sourceType' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsAny(NoteSourceTypes::FEEDS)),
            'sourceId' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'number' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'offset' => (new ValidationSet())
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'order' => (new ValidationSet())
                ->addValidation(fn() => new IsAny(['asc', 'desc', 'ASC', 'DESC'])),
            'search' => new ValidationSet(),
            'from' => new ValidationSet(),
            'to' => new ValidationSet(),
        ];
    }
}
