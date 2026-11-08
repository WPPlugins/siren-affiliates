<?php

namespace Siren\Notes\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Service\Rest\Events\ConversionActionEvent;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Service\Support\ActingMember;

/**
 * Creates a note when a conversion is moved to pending status via a REST action.
 *
 * Listens to the ConversionActionEvent (fired by the interceptor chain after
 * bulk or single-item conversion REST actions), filters for the markPending action,
 * and creates a note for each affected conversion.
 *
 * Only a request raises this event, for the person who made it, and the
 * listener runs inside that request. So the signed-in member is the one who
 * marked the conversions pending, and no engine path reaches this note.
 *
 * @see \Siren\Conversions\Service\Rest\Events\ConversionActionEvent
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForConversionPending implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected ConversionDatastore $conversionDatastore,
        protected EngagementDatastore $engagementDatastore,
        protected ActingMember $member,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles the ConversionActionEvent by creating notes when conversions are marked pending.
     *
     * @param ConversionActionEvent $event
     * @return void
     */
    public function handle(Event $event): void
    {
        if (!$event instanceof ConversionActionEvent) {
            return;
        }

        $request = $event->getRequest();
        $action = $request->getParam('action');

        if ($action !== 'markPending') {
            return;
        }

        $ids = $request->getParam('ids');

        if (!is_array($ids)) {
            return;
        }

        foreach ($ids as $id) {
            $this->createNoteForConversion((int) $id);
        }
    }

    /**
     * Creates a note for a single conversion marked as pending.
     *
     * @param int $conversionId The conversion that was marked pending.
     * @return void
     */
    protected function createNoteForConversion(int $conversionId): void
    {
        $sources = [
            ['sourceId' => $conversionId, 'sourceType' => 'conversion'],
        ];

        $collaboratorId = $this->getCollaboratorId($conversionId);

        if ($collaboratorId !== null) {
            $sources[] = ['sourceId' => $collaboratorId, 'sourceType' => 'collaborator'];
        }

        try {
            $this->noteCreateService->createNote(
                'conversion_pending',
                'conversion',
                $conversionId,
                [...$sources, ...$this->member->sources()],
                $this->member->detailsOrSystem()
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * Resolves the collaborator ID by looking up the conversion's engagement.
     *
     * @param int $conversionId The conversion to look up.
     * @return int|null The collaborator ID, or null if the lookup failed.
     * @see \Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore::find()
     * @see \Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore::find()
     */
    protected function getCollaboratorId(int $conversionId): ?int
    {
        try {
            /** @var \Siren\Conversions\Core\Models\Conversion $conversion */
            $conversion = $this->conversionDatastore->find($conversionId);
            /** @var \Siren\Engagements\Core\Models\Engagement $engagement */
            $engagement = $this->engagementDatastore->find($conversion->getEngagementId());
            return $engagement->getCollaboratorId();
        } catch (RecordNotFoundException $e) {
            // The record is gone. There is nothing to add to the note, and
            // nothing failed, so nothing is logged.
            return null;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }
    }
}
