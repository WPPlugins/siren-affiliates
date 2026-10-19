<?php

namespace Siren\Notes\Engine\Service\Listeners;

use Throwable;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Notes\Core\Services\NoteCreateService;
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
 * The event's `previousStatus`/`newStatus` aren't propagated to the note: the
 * blueprint resolver re-reads the obligation's current state, so the event
 * payload doesn't need to be threaded through.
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
        protected LoggerStrategy $logger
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

        $this->createNoteForObligation($event->getObligationId());
    }

    /**
     * Creates a note for a single obligation status change.
     *
     * @param int $obligationId The obligation that changed status.
     * @return void
     */
    protected function createNoteForObligation(int $obligationId): void
    {
        $sources = [
            ['sourceId' => $obligationId, 'sourceType' => 'obligation'],
        ];

        $collaboratorId = $this->getCollaboratorId($obligationId);

        if ($collaboratorId !== null) {
            $sources[] = ['sourceId' => $collaboratorId, 'sourceType' => 'collaborator'];
        }

        try {
            $this->noteCreateService->createNote(
                'obligation_status_changed',
                'obligation',
                $obligationId,
                $sources
            );
        } catch (Throwable $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);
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
