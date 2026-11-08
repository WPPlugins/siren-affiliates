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
use Siren\Engagements\Core\Models\Engagement;
use Siren\EventForwarding\Core\Services\EventOriginContext;
use Siren\Incentives\Core\Interfaces\IncentiveConfigDatastore;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Notes\Service\Support\ActingMember;

/**
 * Creates a note when a conversion is approved.
 *
 * Looks up the collaborator via the engagement and records a note with
 * conversion and collaborator sources.
 *
 * The note says why when the event shows it without anything added to it:
 *
 *  - Siren Cloud approved it, when the event is one this site raised again
 *    from a Cloud delivery ({@see EventOriginContext}).
 *  - The program's auto-approve setting approved it, when no member did and
 *    the program has auto-approve on. Only
 *    {@see \Siren\Conversions\Engine\Core\Services\TransactionConversionAutoApprover}
 *    approves a conversion with no member, and it does that only for such a program.
 *
 * Otherwise it names the member who approved it, or the system.
 *
 * @see \Siren\Conversions\Core\Events\ConversionApproved
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForConversionApproved implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected EngagementDatastore $engagementDatastore,
        protected ActingMember $member,
        protected LoggerStrategy $logger,
        protected ?IncentiveConfigDatastore $config = null,
        protected ?EventOriginContext $origin = null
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

        $why = $this->why($event->getActorId(), $engagement);

        if ($why === null) {
            $sources = [...$sources, ...$this->member->sourcesForId($event->getActorId())];
        }

        try {
            $this->noteCreateService->createNote(
                'conversion_approved',
                'conversion',
                $conversion->getId(),
                $sources,
                $why === null ? $this->member->detailsForId($event->getActorId()) : ['why' => $why]
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * What approved the conversion when it was not a member: `cloud` for an
     * event raised again from Siren Cloud, `auto_approve` for a program with
     * auto-approve on, or null when the note should name who approved it.
     */
    protected function why(?int $actorId, ?Engagement $engagement): ?string
    {
        if ($this->origin?->isRaisingFromCloud()) {
            return 'cloud';
        }

        if (($actorId !== null && $actorId > 0) || $engagement === null || $this->config === null) {
            return null;
        }

        try {
            return (bool) $this->config->getConfig($engagement->getProgramId(), 'autoApprove') ? 'auto_approve' : null;
        } catch (Throwable $e) {
            return null;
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
