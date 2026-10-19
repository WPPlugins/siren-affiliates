<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Events\ConversionApproved;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\Notes\Core\Services\NoteCreateService;

/**
 * Creates a note when a conversion is approved.
 *
 * Looks up the collaborator via the engagement and records a note with
 * conversion and collaborator sources.
 *
 * @see \Siren\Conversions\Core\Events\ConversionApproved
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForConversionApproved implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected EngagementDatastore $engagementDatastore,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * Handles the ConversionApproved event by creating a note with conversion and collaborator sources.
     *
     * @param ConversionApproved $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $conversion = $event->getConversion();
        $engagement = $this->findEngagement($conversion->getEngagementId());

        $sources = [
            ['sourceId' => $conversion->getId(), 'sourceType' => 'conversion'],
        ];

        if ($conversion->getTransactionId() !== null) {
            $sources[] = ['sourceId' => $conversion->getTransactionId(), 'sourceType' => 'transaction'];
        }

        if ($conversion->getObligationId() !== null) {
            $sources[] = ['sourceId' => $conversion->getObligationId(), 'sourceType' => 'obligation'];
        }

        if ($engagement !== null) {
            $sources[] = ['sourceId' => $engagement->getCollaboratorId(), 'sourceType' => 'collaborator'];
            $sources[] = ['sourceId' => $engagement->getProgramId(), 'sourceType' => 'program'];
            $sources[] = ['sourceId' => $engagement->getOpportunityId(), 'sourceType' => 'opportunity'];
        }

        try {
            $this->noteCreateService->createNote(
                'conversion_approved',
                'conversion',
                $conversion->getId(),
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }

    /**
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
