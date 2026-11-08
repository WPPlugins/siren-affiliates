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
 * Iterates through every conversion in the event, looks up the collaborator and
 * opportunity via the engagement, and records each as a separate note with conversion,
 * program, transaction, collaborator, and opportunity sources.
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
            $engagement = $this->findEngagement($conversion->getEngagementId());

            $sources = [
                ['sourceId' => $conversion->getId(), 'sourceType' => 'conversion'],
                ['sourceId' => $program->getId(), 'sourceType' => 'program'],
            ];

            if ($transaction !== null) {
                $sources[] = ['sourceId' => $transaction->getId(), 'sourceType' => 'transaction'];
            }

            if ($engagement !== null) {
                $sources[] = ['sourceId' => $engagement->getCollaboratorId(), 'sourceType' => 'collaborator'];
                $sources[] = ['sourceId' => $engagement->getOpportunityId(), 'sourceType' => 'opportunity'];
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
     * Reads the conversion's engagement, which holds its collaborator and opportunity.
     *
     * @param int $engagementId The engagement to look up.
     * @return \Siren\Engagements\Core\Models\Engagement|null The engagement, or null if it could not be read.
     * @see \Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore::find()
     */
    protected function findEngagement(int $engagementId): ?\Siren\Engagements\Core\Models\Engagement
    {
        try {
            /** @var \Siren\Engagements\Core\Models\Engagement $engagement */
            $engagement = $this->engagementDatastore->find($engagementId);
            return $engagement;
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
