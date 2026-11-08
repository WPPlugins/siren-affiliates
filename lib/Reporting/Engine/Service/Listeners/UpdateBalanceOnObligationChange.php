<?php

namespace Siren\Reporting\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Events\ObligationCompleted;
use Siren\Obligations\Core\Events\ObligationIssued;
use Siren\Obligations\Core\Events\ObligationStatusChanged;
use Siren\Obligations\Core\Models\Obligation;
use Siren\Obligations\Service\Rest\Events\ObligationActionEvent;
use Siren\Obligations\Service\Services\ObligationLifecycleReader;
use Siren\Reporting\Service\Services\RecalculateCollaboratorBalanceService;
use Siren\Reporting\Service\Services\RollupWrites;

/**
 * Updates collaborator balance aggregates when obligations change.
 *
 * Subscribes to every signal that an obligation has been created, updated
 * or transitioned:
 *
 *  - {@see \Siren\Obligations\Service\Rest\Events\ObligationActionEvent} — REST surface (create / update / delete via individual endpoints)
 *  - {@see \Siren\Obligations\Core\Events\ObligationIssued} — internal create
 *  - {@see \Siren\Obligations\Core\Events\ObligationCompleted} — fulfillment-generated completion
 *  - {@see \Siren\Obligations\Core\Events\ObligationStatusChanged} — generic internal transition (e.g. bulk action, auto-approval)
 *
 * For each event the listener recalculates the total for the
 * (collaborator, currency, status) bucket the obligation now occupies.
 * For status transitions it also recalculates the PREVIOUS bucket so a
 * draft → approved move shifts balance out of draft and into approved —
 * without that, the previous bucket would stay stale. The recalc itself
 * lives in {@see RecalculateCollaboratorBalanceService}, in this domain's
 * Service layer rather than only here in its Engine package, so a caller
 * outside Reporting (a migration, a repair) can bring a bucket current
 * without reaching into the engine.
 *
 * Per-event branching is delegated to {@see ObligationLifecycleReader}; this
 * class focuses on the recalc itself.
 *
 * A REST status update fires both `ObligationActionEvent::Update` (via the
 * generic REST `EventInterceptor`) and `ObligationStatusChanged` (broadcast
 * inline by `UpdateObligation::getResponse()` via `ObligationStatusBroadcaster`),
 * so this listener runs on both. Each event carries information the other
 * doesn't: `ObligationActionEvent::Update` is the catch-all "obligation field
 * changed" signal we need for value-only edits where status didn't move, while
 * `ObligationStatusChanged` carries the previous status needed for cross-bucket
 * reconciliation. The current bucket therefore gets recalculated twice on a
 * status update, but the recalc is idempotent — a small price for clean event
 * semantics on each surface.
 *
 * The balance is written once the work that changed the obligation is saved,
 * so a balance that can't be written never costs that work. See
 * {@see RollupWrites}.
 *
 * @implements CanHandle<ObligationActionEvent|ObligationIssued|ObligationCompleted|ObligationStatusChanged>
 */
class UpdateBalanceOnObligationChange implements CanHandle
{
    protected ObligationDatastore $obligationDatastore;
    protected RecalculateCollaboratorBalanceService $recalculator;
    protected ObligationLifecycleReader $reader;
    protected LoggerStrategy $logger;
    protected RollupWrites $rollups;

    public function __construct(
        ObligationDatastore $obligationDatastore,
        RecalculateCollaboratorBalanceService $recalculator,
        ObligationLifecycleReader $reader,
        LoggerStrategy $logger,
        RollupWrites $rollups
    )
    {
        $this->obligationDatastore = $obligationDatastore;
        $this->recalculator = $recalculator;
        $this->reader = $reader;
        $this->logger = $logger;
        $this->rollups = $rollups;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        $this->rollups->guard(fn() => $this->recalculateFor($event));
    }

    protected function recalculateFor(Event $event): void
    {
        if (!$this->reader->isRelevant($event)) {
            return;
        }

        $obligationId = $this->reader->idOf($event);
        if ($obligationId === null) {
            return;
        }

        try {
            /** @var Obligation $obligation */
            $obligation = $this->obligationDatastore->find($obligationId);

            // A test sale's reward is never owed, so no balance moves for it.
            if ($obligation->isFromTestSale()) {
                return;
            }

            $statuses = [$obligation->getStatus()];

            // Recalculate the previous status bucket too whenever a status
            // change is signaled. Without this, the balance at the previous
            // status would stay stale.
            $previousStatus = $this->reader->previousStatusOf($event);
            if ($previousStatus !== null && $previousStatus !== $obligation->getStatus()) {
                $statuses[] = $previousStatus;
            }

            $collaboratorId = $obligation->getCollaboratorId();
            $currency = $obligation->getAwardType();

            $this->rollups->afterSave(function () use ($collaboratorId, $currency, $statuses): void {
                foreach ($statuses as $status) {
                    $this->recalculator->recalculateBalance($collaboratorId, $currency, $status);
                }
            });
        } catch (RecordNotFoundException $e) {
            // Obligation has already been deleted; nothing to recalculate.
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
