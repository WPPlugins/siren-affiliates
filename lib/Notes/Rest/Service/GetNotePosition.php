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
use Siren\Notes\Core\Datastores\Note\Interfaces\NoteDatastore;
use Siren\Notes\Core\Datastores\NoteSource\NoteSourceDatastore;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Services\NoteSourceReadScope;
use Siren\Notes\Service\Providers\NotesServiceConfigurationProvider;

/**
 * Returns a note's position within a source entity's unfiltered timeline.
 *
 * Endpoint: GET /notes/{id}/position?sourceType=X&sourceId=Y&order=DESC
 *
 * Response: { "offset": N, "total": T }
 *
 * Used by the Activity timeline "jump to this note" affordance on search
 * results — the frontend fetches pages 0..ceil(offset / pageSize) and scrolls
 * the target note into view.
 *
 * A record whose feed the request may not read ({@see NoteSourceReadScope})
 * answers 404, as the feed itself does.
 */
class GetNotePosition implements Controller, HasMiddleware, HasValidations
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    protected NotesServiceConfigurationProvider $config;
    protected Response $response;
    protected NoteDatastore $datastore;
    protected NoteSourceDatastore $noteSources;
    protected CurrentContextResolverStrategy $currentContextResolver;

    public function __construct(
        NotesServiceConfigurationProvider $config,
        Response                          $response,
        NoteDatastore                     $datastore,
        NoteSourceDatastore               $noteSources,
        AuthPolicyEvaluatorService        $authPolicyEvaluatorService,
        CurrentContextResolverStrategy    $currentContextResolver,
        protected ?NoteSourceReadScope    $readScope = null
    ) {
        $this->config = $config;
        $this->response = $response;
        $this->datastore = $datastore;
        $this->noteSources = $noteSources;
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        try {
            $noteId = (int) $request->getParam('id');
            $sourceType = (string) $request->getParam('sourceType');
            $sourceId = (int) $request->getParam('sourceId');
            $order = strtoupper((string) ($request->getParam('order') ?? 'DESC'));

            if ($this->readScope !== null && !$this->readScope->mayRead($sourceType, $sourceId)) {
                $this->response->setStatus(404);
                return $this->response;
            }

            $timelineIds = $this->noteSources->getNoteIdsFromSource($sourceId, $sourceType);

            // A note the feed leaves out has no place in it.
            if ($this->readScope !== null && $timelineIds !== []) {
                $timelineIds = array_values(array_diff(array_map('intval', $timelineIds), $this->readScope->hiddenNoteIds($this->noteSources)));
            }

            if (empty($timelineIds) || !in_array($noteId, array_map('intval', $timelineIds), true)) {
                $this->response->setStatus(404);
                return $this->response;
            }

            $timelineIds = array_map('intval', $timelineIds);
            if ($order === 'ASC') {
                sort($timelineIds);
            } else {
                rsort($timelineIds);
            }

            $offset = array_search($noteId, $timelineIds, true);
            if ($offset === false) {
                $this->response->setStatus(404);
                return $this->response;
            }

            $this->response->setJson([
                'offset' => (int) $offset,
                'total' => count($timelineIds),
            ])->setStatus(200);
        } catch (DatastoreErrorException $e) {
            $this->response->setError('Something went wrong when resolving the note position', 500);
        }

        return $this->response;
    }

    public function getMethod(): string
    {
        return Method::Get;
    }

    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/{id}/position';
    }

    public function getMiddleware(Request $request): array
    {
        return [
            $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Read, Note::class),
            new ValidationMiddleware($this),
        ];
    }

    /**
     * @return array<string, ValidationSet>
     */
    public function getValidations(): array
    {
        return [
            'sourceType' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsAny([
                    'collaborator', 'obligation', 'conversion', 'payout',
                    'fulfillment', 'engagement', 'transaction', 'program',
                    'opportunity', 'distribution', 'distributor', 'org',
                    'collaborator_group', 'property', 'customer', 'coupon', 'product',
                    'application_form',
                    'notification',
                    'notification_rule',
                ])),
            'sourceId' => (new ValidationSet())->setRequired()
                ->addValidation(fn() => new IsType(BasicTypes::Integer)),
            'order' => (new ValidationSet())
                ->addValidation(fn() => new IsAny(['asc', 'desc', 'ASC', 'DESC'])),
        ];
    }
}
