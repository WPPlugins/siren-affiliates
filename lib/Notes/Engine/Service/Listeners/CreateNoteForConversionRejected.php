<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Events\ConversionRejected;
use Siren\Engagements\Core\Datastores\Engagement\Interfaces\EngagementDatastore;
use Siren\EventForwarding\Core\Services\EventOriginContext;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Service\Support\ActingMember;

/**
 * Creates a note when a conversion is rejected.
 *
 * Looks up the collaborator via the engagement and records a note with
 * conversion, engagement and collaborator sources. A person's rejection
 * names the member, or the system when none acted. A refund that cancels
 * the conversion gets its own wording and names no one. A rejection this
 * site raised again from a Siren Cloud delivery says Siren Cloud rejected
 * it, since the event does not say who did ({@see EventOriginContext}).
 *
 * @see \Siren\Conversions\Core\Events\ConversionRejected
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForConversionRejected implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected EngagementDatastore $engagementDatastore,
        protected ActingMember $member,
        protected LoggerStrategy $logger,
        protected ?EventOriginContext $origin = null
    ) {
    }

    /**
     * Handles the ConversionRejected event by creating a note with conversion and collaborator sources.
     *
     * @param ConversionRejected $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $conversion = $event->getConversion();
        $engagement = $this->findEngagement($conversion->getEngagementId());

        $sources = [
            ['sourceId' => $conversion->getId(), 'sourceType' => 'conversion'],
        ];

        // The conversion knows its engagement, so that link stays even when
        // the engagement can no longer be read.
        if ($conversion->getEngagementId() > 0) {
            $sources[] = ['sourceId' => $conversion->getEngagementId(), 'sourceType' => 'engagement'];
        }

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

        // A refund that cancels a conversion has its own wording. No member
        // rejected it, so the note names none. It keeps the status the
        // conversion held before, so the note can say whether the refund
        // cancelled a pending conversion or reversed an approved one.
        $afterRefund = $event->isAfterRefund();
        $fromCloud = !$afterRefund && (bool) $this->origin?->isRaisingFromCloud();

        if (!$afterRefund && !$fromCloud) {
            $sources = [...$sources, ...$this->member->sourcesForId($event->getActorId())];
        }

        $details = match (true) {
            $afterRefund => $this->statusBefore($conversion),
            $fromCloud => ['why' => 'cloud'],
            default => $this->member->detailsForId($event->getActorId()),
        };

        try {
            $this->noteCreateService->createNote(
                $afterRefund ? 'conversion_cancelled_by_refund' : 'conversion_rejected',
                'conversion',
                $conversion->getId(),
                $sources,
                $details
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * The status the conversion held before a refund cancelled it.
     *
     * {@see \Siren\Conversions\Engine\Core\Listeners\CancelConversions}
     * raises the event with the conversion as it was read before the update,
     * so its status is the one before. A conversion that already reads
     * rejected was rejected before the refund came. A status that is not one
     * of a conversion's own is not kept, and the note then reads the wording
     * that is true either way.
     *
     * @return array{previousStatus?: string}
     */
    protected function statusBefore(\Siren\Conversions\Core\Models\Conversion $conversion): array
    {
        $status = $conversion->getStatus();

        return in_array($status, ['pending', 'approved', 'complete', 'rejected'], true) ? ['previousStatus' => $status] : [];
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
