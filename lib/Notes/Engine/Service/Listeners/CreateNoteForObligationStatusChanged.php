<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Notes\Core\Services\NoteCreateService;
use Siren\Obligations\Core\Datastores\ObligationSupersession\ObligationSupersessionDatastore;
use Siren\Obligations\Core\Enums\ObligationStatuses;
use Siren\Notes\Service\Support\ActingMember;
use Siren\Notes\Core\Support\StatusChange;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Events\ObligationStatusChanged;

/**
 * Creates a note when an obligation's status transitions.
 *
 * Listens to {@see ObligationStatusChanged}, the canonical signal that an
 * obligation has actually moved between statuses. Both the REST surface (via
 * `UpdateObligation` / `ObligationBulkAction`) and the internal handlers
 * (auto-approval, distribution, incentive flows) broadcast the same event
 * through {@see \Siren\Obligations\Core\Services\ObligationStatusBroadcaster},
 * so listening here covers REST and internal flows with one binding and avoids
 * the double-create problem of also listening to `ObligationActionEvent`
 * (which fires once per REST call and would duplicate notes when REST also
 * broadcasts a status transition).
 *
 * Value-only REST mutations (no status change) do NOT broadcast this event,
 * so the listener is naturally limited to actual transitions.
 *
 * The note keeps the status before and after, so a feed shows the status at
 * the time of the change and not the obligation's current one. It names the
 * member whose request caused the change, or the system when none did.
 *
 * It also links the obligation's conversion and sale, read when the note is
 * written. When no member is on the event, the conversion's status can say
 * why, because only one engine path makes each of these moves with no member:
 *
 *  - To rejected while the conversion is rejected: the conversion's
 *    rejection rejected its reward ({@see \Siren\Incentives\Engine\Core\Handlers\RejectObligations}).
 *  - From draft to approved while the conversion is approved: its approval made the
 *    reward payable ({@see \Siren\Conversions\Engine\Core\Listeners\MarkObligationsAsApproved}).
 *  - From approved to draft while the conversion is pending: moving it back to
 *    pending took the reward back ({@see \Siren\Conversions\Engine\Core\Listeners\DemoteObligationOnConversionPending}).
 *
 * A move with a member could also be that member changing the obligation by
 * hand, so its note names the member and gives no reason.
 *
 * A change that knows its own reason says it on the event, and the note
 * keeps that reason: a reward cancelled because its collaborator was turned
 * away before they were ever active
 * ({@see \Siren\Obligations\Core\Services\RewardsEarnedBeforeActive}).
 *
 * A reward that a refund of part of the sale replaced gets no note here. The
 * refund notes say what happened to it, and which obligation took its place
 * ({@see \Siren\Incentives\Engine\Core\Services\ObligationRecalculationService}).
 *
 * @see \Siren\Obligations\Core\Events\ObligationStatusChanged
 * @see \Siren\Obligations\Core\Services\ObligationStatusBroadcaster
 * @see \Siren\Notes\Core\Services\NoteCreateService::createNote()
 */
class CreateNoteForObligationStatusChanged implements CanHandle
{
    public function __construct(
        protected NoteCreateService $noteCreateService,
        protected ObligationDatastore $obligationDatastore,
        protected ActingMember $member,
        protected LoggerStrategy $logger,
        protected ?ConversionDatastore $conversions = null,
        protected ?ObligationSupersessionDatastore $supersessions = null
    ) {
    }

    /**
     * Handles ObligationStatusChanged by creating a note tagged to the
     * obligation and (when resolvable) the collaborator.
     *
     * @param ObligationStatusChanged $event
     * @return void
     */
    public function handle(Event $event): void
    {
        if (!$event instanceof ObligationStatusChanged) {
            return;
        }

        $change = new StatusChange($event->getNewStatus(), $event->getPreviousStatus());

        // The status did not change, so there is nothing to note.
        if (!$change->isChange()) {
            return;
        }

        $this->createNoteForObligation($event->getObligationId(), $change, $event->getActorId(), $event->getWhy());
    }

    /**
     * Creates a note for a single obligation status change.
     *
     * @param int $obligationId The obligation that changed status.
     * @param StatusChange $change The status it moved from and to.
     * @param int|null $actorId The member who made the change, or null when the engine did.
     * @param string|null $given Why the engine made the change, when the change itself said.
     * @return void
     */
    protected function createNoteForObligation(int $obligationId, StatusChange $change, ?int $actorId, ?string $given = null): void
    {
        $byMember = $actorId !== null && $actorId > 0;

        // A refund of part of the sale replaced it, and the refund notes say so.
        if (!$byMember && $change->getNewStatus() === ObligationStatuses::Rejected && $this->wasReplaced($obligationId)) {
            return;
        }

        $sources = [
            ['sourceId' => $obligationId, 'sourceType' => 'obligation'],
        ];

        $collaboratorId = $this->getCollaboratorId($obligationId);

        if ($collaboratorId !== null) {
            $sources[] = ['sourceId' => $collaboratorId, 'sourceType' => 'collaborator'];
        }

        $conversion = $this->conversionOf($obligationId);

        if ($conversion !== null) {
            $sources[] = ['sourceId' => $conversion->getId(), 'sourceType' => 'conversion'];

            if ($conversion->getTransactionId() !== null) {
                $sources[] = ['sourceId' => $conversion->getTransactionId(), 'sourceType' => 'transaction'];
            }
        }

        $why = $given ?? ($byMember || $conversion === null ? null : $this->why($change, $conversion));

        try {
            $this->noteCreateService->createNote(
                'obligation_status_changed',
                'obligation',
                $obligationId,
                [...$sources, ...$this->member->sourcesForId($actorId)],
                $change->details() + ($why === null ? $this->member->detailsForId($actorId) : ['why' => $why])
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * Why the obligation moved, from its conversion's status, when only one
     * engine path makes that move with no member. Null otherwise.
     */
    protected function why(StatusChange $change, Conversion $conversion): ?string
    {
        $status = $conversion->getStatus();

        return match (true) {
            $change->getNewStatus() === ObligationStatuses::Rejected && $status === 'rejected' => 'conversion_rejected',
            $change->getNewStatus() === ObligationStatuses::Approved && $change->getPreviousStatus() === ObligationStatuses::Draft && $status === 'complete' => 'conversion_approved',
            $change->getNewStatus() === ObligationStatuses::Draft && $change->getPreviousStatus() === ObligationStatuses::Approved && $status === 'pending' => 'conversion_pending',
            default => null,
        };
    }

    /**
     * The conversion the obligation pays for, or null when none can be read.
     */
    protected function conversionOf(int $obligationId): ?Conversion
    {
        if ($this->conversions === null) {
            return null;
        }

        try {
            $conversion = $this->conversions->findBy('obligationId', $obligationId);
        } catch (RecordNotFoundException $e) {
            return null;
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return null;
        }

        return $conversion instanceof Conversion ? $conversion : null;
    }

    /**
     * Whether a refund of part of the sale replaced this obligation. Only a
     * record of that answers yes. A failed read answers no, so the note is
     * written.
     */
    protected function wasReplaced(int $obligationId): bool
    {
        if ($this->supersessions === null) {
            return false;
        }

        try {
            return $this->supersessions->andWhere([
                ['column' => 'supersededObligationId', 'operator' => '=', 'value' => $obligationId],
            ], 1) !== [];
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
            return false;
        }
    }

    /**
     * Resolves the collaborator ID from an obligation record.
     *
     * @param int $obligationId The obligation to look up.
     * @return int|null The collaborator ID, or null if the obligation could not be found.
     * @see \Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore::find()
     */
    protected function getCollaboratorId(int $obligationId): ?int
    {
        try {
            /** @var \Siren\Obligations\Core\Models\Obligation $obligation */
            $obligation = $this->obligationDatastore->find($obligationId);
            return $obligation->getCollaboratorId();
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
