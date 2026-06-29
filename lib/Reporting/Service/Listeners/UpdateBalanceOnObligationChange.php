<?php

namespace Siren\Reporting\Service\Listeners;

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
use Siren\Reporting\Core\Interfaces\CollaboratorBalanceDatastore;
use Siren\Reporting\Core\Models\CollaboratorBalance;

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
 * draft → pending move shifts balance out of draft and into pending —
 * without that, the previous bucket would stay stale.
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
 * @implements CanHandle<ObligationActionEvent|ObligationIssued|ObligationCompleted|ObligationStatusChanged>
 */
class UpdateBalanceOnObligationChange implements CanHandle
{
    protected ObligationDatastore $obligationDatastore;
    protected CollaboratorBalanceDatastore $balanceDatastore;
    protected ObligationLifecycleReader $reader;
    protected LoggerStrategy $logger;

    public function __construct(
        ObligationDatastore $obligationDatastore,
        CollaboratorBalanceDatastore $balanceDatastore,
        ObligationLifecycleReader $reader,
        LoggerStrategy $logger
    )
    {
        $this->obligationDatastore = $obligationDatastore;
        $this->balanceDatastore = $balanceDatastore;
        $this->reader = $reader;
        $this->logger = $logger;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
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

            $this->recalculateBalance(
                $obligation->getCollaboratorId(),
                $obligation->getAwardType(),
                $obligation->getStatus()
            );

            // Recalculate the previous status bucket too whenever a status
            // change is signaled. Without this, the balance at the previous
            // status would stay stale.
            $previousStatus = $this->reader->previousStatusOf($event);
            if ($previousStatus !== null && $previousStatus !== $obligation->getStatus()) {
                $this->recalculateBalance(
                    $obligation->getCollaboratorId(),
                    $obligation->getAwardType(),
                    $previousStatus
                );
            }
        } catch (RecordNotFoundException $e) {
            // Obligation has already been deleted; nothing to recalculate.
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Recalculate the balance for a specific collaborator/currency/status combination.
     *
     * @param int $collaboratorId
     * @param string $currency
     * @param string $status
     * @return void
     */
    protected function recalculateBalance(int $collaboratorId, string $currency, string $status): void
    {
        try {
            // Calculate total from obligations
            $obligations = $this->obligationDatastore->andWhere([
                ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
                ['column' => 'awardType', 'operator' => '=', 'value' => $currency],
                ['column' => 'status', 'operator' => '=', 'value' => $status],
            ]);

            $total = 0;
            foreach ($obligations as $obligation) {
                /** @var Obligation $obligation */
                $total += $obligation->getValue();
            }

            // Find existing balance record
            $balances = $this->balanceDatastore->andWhere([
                ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
                ['column' => 'currency', 'operator' => '=', 'value' => $currency],
                ['column' => 'status', 'operator' => '=', 'value' => $status],
            ]);

            if (count($balances) > 0) {
                /** @var CollaboratorBalance $balance */
                $balance = $balances[0];

                // Update existing record
                $this->balanceDatastore->update($balance->getId(), [
                    'totalValue' => $total,
                ]);
            } else {
                // Create new record
                $this->balanceDatastore->create([
                    'collaboratorId' => $collaboratorId,
                    'currency' => $currency,
                    'status' => $status,
                    'totalValue' => $total,
                ]);
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }
}
