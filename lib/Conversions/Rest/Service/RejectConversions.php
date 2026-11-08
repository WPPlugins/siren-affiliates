<?php

namespace Siren\Conversions\Rest\Service;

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
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasMiddleware;
use Siren\Vendor\PHPNomad\Rest\Interfaces\HasValidations;
use Siren\Vendor\PHPNomad\Rest\Middleware\ValidationMiddleware;
use Siren\Vendor\PHPNomad\Rest\Validations\IsType;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Conversions\Core\Services\ConversionRejectService;
use Siren\Conversions\Rest\Service\Providers\ConversionsServiceConfigurationProvider;
use Siren\Core\Interfaces\RunsInUnitOfWork;
use Siren\Core\Service\Middlewares\ReferencedRecordsMiddlewareFactory;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Engagements\Core\Models\Engagement;
use Siren\Notes\Core\Exceptions\HandwrittenNoteRejected;
use Siren\Notes\Core\Models\Note;
use Siren\Notes\Core\Support\HandwrittenNote;
use Siren\Notes\Service\Services\HandwrittenNoteService;
use Siren\Notes\Service\Support\ActingMember;

/**
 * Rejects conversions a member chose, with the reason they gave, if any.
 *
 * Endpoint: POST /conversions/reject
 *
 * Params:
 * - ids: The conversions to reject, one or many.
 * - reason: Optional. Why, in at most {@see HandwrittenNote::MAX_REASON_LENGTH}
 *   characters, with records named as `{type:id}`.
 *
 * Each conversion is rejected by {@see ConversionRejectService} as the member,
 * as `POST /conversions/bulk` does. The reason is then written on it as a
 * handwritten note by {@see HandwrittenNoteService}, by the same member, and
 * linked to the conversion's sale, reward, program and collaborator where the
 * member may read them. It is tied to the note recording the rejection, and
 * the activity feed shows the two together.
 *
 * Neither service, nor the event a rejection raises, carries the reason. This
 * controller only puts the two together. Email and IP addresses in the reason
 * are hidden before it is stored ({@see HandwrittenNoteService}). It runs in
 * one unit of work, so a reason that cannot be saved leaves every conversion as
 * it was. The reason is checked before anything changes, so that holds on
 * WordPress too, where a unit of work cannot undo writes.
 */
class RejectConversions implements Controller, HasMiddleware, HasValidations, RunsInUnitOfWork
{
    use CanCreateAuthMiddlewareFromCurrentContext;

    public function __construct(
        protected Response $response,
        protected ConversionsServiceConfigurationProvider $config,
        protected ConversionDatastore $conversions,
        protected ConversionRejectService $rejectService,
        protected HandwrittenNoteService $notes,
        protected EngagementDatastore $engagements,
        protected ActingMember $member,
        protected ReferencedRecordsMiddlewareFactory $references,
        AuthPolicyEvaluatorService $authPolicyEvaluatorService,
        CurrentContextResolverStrategy $currentContextResolver
    ) {
        $this->authPolicyEvaluatorService = $authPolicyEvaluatorService;
        $this->currentContextResolver = $currentContextResolver;
    }

    public function getResponse(Request $request): Response
    {
        $reason = $this->reasonIn($request);

        if (mb_strlen($reason) > HandwrittenNote::MAX_REASON_LENGTH) {
            $this->response->setError('A reason can hold at most ' . HandwrittenNote::MAX_REASON_LENGTH . ' characters.', 400);

            return $this->response;
        }

        $author = $this->member->current();

        if ($reason !== '' && $author === null) {
            $this->response->setError('Sign in to give a reason.', 401);

            return $this->response;
        }

        $rejected = 0;
        $ids = (array) $request->getParam('ids');

        try {
            if ($reason !== '' && $ids !== []) {
                $this->notes->check($reason, 'conversion', (int) reset($ids));
            }

            foreach ($ids as $id) {
                $conversion = $this->find((int) $id);

                if ($conversion === null || $this->rejectService->rejectConversionsByMember($conversion) === 0) {
                    continue;
                }

                $rejected++;

                if ($reason !== '') {
                    $note = $this->notes->write($reason, 'conversion', $conversion->getId(), $author['id']);
                    $this->notes->attach($note, $this->relatedTo($conversion));
                    $this->notes->linkReasonToRejection($note, $conversion->getId());
                }
            }
        } catch (HandwrittenNoteRejected $e) {
            $this->response->setError($e->getMessage(), $e->getStatus());

            return $this->response;
        } catch (DatastoreErrorException $e) {
            $this->response->setError('Something went wrong when saving the reason', 500);

            return $this->response;
        }

        $this->response->setJson(['success' => true, 'affected' => $rejected])->setStatus(200);

        return $this->response;
    }

    /**
     * The reason the request gives, or an empty string. Validation refuses a
     * reason that is not text, and it runs after the middleware is built.
     */
    protected function reasonIn(Request $request): string
    {
        $reason = $request->getParam('reason');

        return is_string($reason) ? trim($reason) : '';
    }

    protected function find(int $id): ?Conversion
    {
        try {
            $conversion = $this->conversions->find($id);
        } catch (RecordNotFoundException|DatastoreErrorException $e) {
            return null;
        }

        return $conversion instanceof Conversion ? $conversion : null;
    }

    /**
     * The records the reason is about besides the conversion: its sale, its
     * reward, and the program and collaborator of its engagement.
     *
     * @return list<array{sourceType: string, sourceId: int}>
     */
    protected function relatedTo(Conversion $conversion): array
    {
        $records = [];

        if ($conversion->getTransactionId() !== null) {
            $records[] = ['sourceType' => 'transaction', 'sourceId' => $conversion->getTransactionId()];
        }

        if ($conversion->getObligationId() !== null) {
            $records[] = ['sourceType' => 'obligation', 'sourceId' => $conversion->getObligationId()];
        }

        try {
            $engagement = $this->engagements->find($conversion->getEngagementId());
        } catch (RecordNotFoundException|DatastoreErrorException $e) {
            $engagement = null;
        }

        if ($engagement instanceof Engagement) {
            $records[] = ['sourceType' => 'program', 'sourceId' => $engagement->getProgramId()];
            $records[] = ['sourceType' => 'collaborator', 'sourceId' => $engagement->getCollaboratorId()];
        }

        return $records;
    }

    public function getMethod(): string
    {
        return Method::Post;
    }

    public function getEndpoint(): string
    {
        return $this->config->getEndpointBase() . '/reject';
    }

    public function getMiddleware(Request $request): array
    {
        $middleware = [$this->createAuthMiddlewareFromCurrentContext(ActionTypes::Update, Conversion::class)];

        // A reason is a note, so the member must be allowed to write one.
        if ($this->reasonIn($request) !== '') {
            $middleware[] = $this->createAuthMiddlewareFromCurrentContext(ActionTypes::Create, Note::class);
        }

        return [
            ...$middleware,
            new ValidationMiddleware($this),
            // Caps the list, and keeps only ids that exist in the caller's scope.
            $this->references->forBulkIds($this->conversions),
        ];
    }

    public function getValidations(): array
    {
        return [
            'ids' => (new ValidationSet())->setRequired()->addValidation(fn() => new IsType(BasicTypes::Array)),
            'reason' => (new ValidationSet())->addValidation(fn() => new IsType(BasicTypes::String)),
        ];
    }
}
