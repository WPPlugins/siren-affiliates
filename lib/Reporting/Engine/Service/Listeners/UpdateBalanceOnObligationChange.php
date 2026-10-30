<?php

namespace Siren\Reporting\Engine\Service\Listeners;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DuplicateEntryException;
use Siren\Core\Support\DuplicateKeyError;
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
 * draft → approved move shifts balance out of draft and into approved —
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
    /** How often a balance is rewritten when its sum moves under it. */
    protected const MAX_ATTEMPTS = 3;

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

            // A test sale's reward is never owed, so no balance moves for it.
            if ($obligation->isFromTestSale()) {
                return;
            }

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
            // The balance is the sum of the obligations in this bucket, read
            // and then written. Two changes arriving together can write in
            // the other order than they read, which leaves the older sum in
            // place. So after writing, the sum is read once more, and when it
            // has moved the balance is written again. The request that writes
            // last always checks after its write, so the row ends on the sum
            // of everything that was committed.
            for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
                $total = $this->sumObligations($collaboratorId, $currency, $status);

                $this->writeBalance($collaboratorId, $currency, $status, $total);

                if ($this->sumObligations($collaboratorId, $currency, $status) === $total) {
                    return;
                }
            }
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function sumObligations(int $collaboratorId, string $currency, string $status): int
    {
        $obligations = $this->obligationDatastore->andWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'awardType', 'operator' => '=', 'value' => $currency],
            ['column' => 'status', 'operator' => '=', 'value' => $status],
        ]);

        $total = 0;
        foreach ($obligations as $obligation) {
            /** @var Obligation $obligation */
            if ($obligation->isFromTestSale()) {
                continue;
            }

            $total += $obligation->getValue();
        }

        return $total;
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function writeBalance(int $collaboratorId, string $currency, string $status, int $total): void
    {
        $balance = $this->findBalance($collaboratorId, $currency, $status);

        if ($balance === null) {
            try {
                $this->balanceDatastore->create([
                    'collaboratorId' => $collaboratorId,
                    'currency' => $currency,
                    'status' => $status,
                    'totalValue' => $total,
                ]);

                return;
            } catch (DatastoreErrorException $e) {
                if (!$e instanceof DuplicateEntryException && !DuplicateKeyError::matches($e)) {
                    throw $e;
                }
            }

            // Another request created the row between the look and the
            // insert. Write this total to that row, and do not drop it.
            $balance = $this->findBalance($collaboratorId, $currency, $status);

            if ($balance === null) {
                throw new DatastoreErrorException('The balance could not be read back after a duplicate-key error.');
            }
        }

        $this->balanceDatastore->update($balance->getId(), [
            'totalValue' => $total,
        ]);
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function findBalance(int $collaboratorId, string $currency, string $status): ?CollaboratorBalance
    {
        $balances = $this->balanceDatastore->andWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'currency', 'operator' => '=', 'value' => $currency],
            ['column' => 'status', 'operator' => '=', 'value' => $status],
        ]);

        $balance = $balances[0] ?? null;

        return $balance instanceof CollaboratorBalance ? $balance : null;
    }
}
