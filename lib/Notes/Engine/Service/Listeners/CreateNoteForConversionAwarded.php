<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Events\ConversionsAwarded;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates a note for each conversion when conversions are awarded.
 *
 * Iterates through every conversion in the event, looks up the collaborator via the
 * engagement, and records each as a separate note with conversion, collaborator, and
 * program sources.
 *
 * @see \Siren\Conversions\Core\Events\ConversionsAwarded
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForConversionAwarded implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected EngagementDatastore $engagementDatastore,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles the ConversionsAwarded event by creating a note per conversion.
     *
     * @param ConversionsAwarded $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $program = $event->getProgram();
        $transaction = $event->getTransaction();

        foreach ($event->getConversions() as $conversion) {
            $collaboratorId = $this->getCollaboratorIdFromEngagement($conversion->getEngagementId());

            $sources = [
                ['sourceId' => $conversion->getId(), 'sourceType' => 'conversion'],
                ['sourceId' => $program->getId(), 'sourceType' => 'program'],
            ];

            if ($transaction !== null) {
                $sources[] = ['sourceId' => $transaction->getId(), 'sourceType' => 'transaction'];
            }

            if ($collaboratorId !== null) {
                $sources[] = ['sourceId' => $collaboratorId, 'sourceType' => 'collaborator'];
            }

            try {
                $this->noteCreateService->createNote(
                    'conversion_awarded',
                    'conversion',
                    $conversion->getId(),
                    $sources
                );
            } catch (Throwable $e) {
                $this->logger->error($e->getMessage(), ['exception' => $e]);
            }
        }
    }

    /**
     * Resolves the collaborator ID from an engagement record.
     *
     * @param int $engagementId The engagement to look up.
     * @return int|null The collaborator ID, or null if the engagement could not be found.
     * @see \Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore::find()
     */
    protected function getCollaboratorIdFromEngagement(int $engagementId): ?int
    {
        try {
            /** @var \Siren\Engagements\Core\Models\Engagement $engagement */
            $engagement = $this->engagementDatastore->find($engagementId);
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
