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
use Siren\Reporting\Core\Interfaces\CollaboratorEarningsPeriodDatastore;
use Siren\Reporting\Core\Models\CollaboratorEarningsPeriod;
use Siren\Reporting\Service\Services\RollupWrites;

/**
 * Updates collaborator earnings period aggregates when obligations change.
 *
 * Uses incremental delta updates for O(1) performance per change. Three
 * paths produce a delta:
 *
 *  - Direct creation into an earning status: adds the value to the period.
 *  - Approval / completion (transition INTO an earning status): adds value.
 *  - Refund / rejection (transition OUT of an earning status): subtracts value.
 *
 * Subscribes to every obligation lifecycle event:
 *
 *  - {@see \Siren\Obligations\Service\Rest\Events\ObligationActionEvent} — REST surface
 *  - {@see \Siren\Obligations\Core\Events\ObligationIssued} — internal create
 *  - {@see \Siren\Obligations\Core\Events\ObligationCompleted} — fulfillment completion
 *  - {@see \Siren\Obligations\Core\Events\ObligationStatusChanged} — generic internal transition
 *
 * Per-event branching is delegated to {@see ObligationLifecycleReader}.
 *
 * A REST status update fires both `ObligationActionEvent::Update` (via the
 * generic REST `EventInterceptor`) and `ObligationStatusChanged` (broadcast
 * inline by `UpdateObligation::getResponse()` via `ObligationStatusBroadcaster`),
 * so this listener runs on both. Each event carries information the other
 * doesn't: `ObligationActionEvent::Update` is the catch-all "obligation field
 * changed" signal we still want for value-only edits where status didn't move,
 * while `ObligationStatusChanged` carries the previous status needed to flip
 * the earning delta correctly. The delta path only fires when a previous
 * status is known, so the action event is effectively a no-op on a status
 * transition and the status-changed event drives the single delta — a small
 * redundancy in dispatch for clean event semantics on each surface.
 *
 * The delta is worked out when the event fires, from the status the obligation
 * has at that moment. It is written once the work that changed the obligation
 * is saved, so a period that can't be written never costs that work. See
 * {@see RollupWrites}. A sale creates an obligation and approves it in one unit
 * of work, so working out the delta later would see it approved on both events
 * and count it twice.
 *
 * Note: A nightly batch job should run ComputeEarningsPeriodsService to
 * reconcile any drift that may occur over time.
 *
 * @see \Siren\Reporting\Service\Services\ComputeEarningsPeriodsService
 *
 * @implements CanHandle<ObligationActionEvent|ObligationIssued|ObligationCompleted|ObligationStatusChanged>
 */
class UpdateEarningsPeriodOnObligationChange implements CanHandle
{
    /**
     * Statuses that count as earnings.
     */
    protected const EARNING_STATUSES = ['approved', 'complete'];

    protected ObligationDatastore $obligationDatastore;
    protected CollaboratorEarningsPeriodDatastore $earningsDatastore;
    protected ObligationLifecycleReader $reader;
    protected LoggerStrategy $logger;
    protected RollupWrites $rollups;

    public function __construct(
        ObligationDatastore $obligationDatastore,
        CollaboratorEarningsPeriodDatastore $earningsDatastore,
        ObligationLifecycleReader $reader,
        LoggerStrategy $logger,
        RollupWrites $rollups
    ) {
        $this->obligationDatastore = $obligationDatastore;
        $this->earningsDatastore = $earningsDatastore;
        $this->reader = $reader;
        $this->logger = $logger;
        $this->rollups = $rollups;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        $this->rollups->guard(fn() => $this->recordChange($event));
    }

    protected function recordChange(Event $event): void
    {
        if (!$this->reader->isRelevant($event)) {
            return;
        }

        $obligationId = $this->reader->idOf($event);
        if ($obligationId === null) {
            return;
        }

        $isCreate = $this->reader->isCreate($event);
        // For ObligationCompleted the embedded model is a pre-update snapshot
        // (that's why its status is the previous status); the reader returns
        // that status here. The post-update obligation is loaded below so the
        // current status reflects the completion.
        // @see \Siren\Fulfillments\Service\Services\FulfillmentGenerationService
        $previousStatus = $this->reader->previousStatusOf($event);

        try {
            /** @var Obligation $obligation */
            $obligation = $this->obligationDatastore->find($obligationId);

            // A test sale's reward is never earned, whatever its status.
            if ($obligation->isFromTestSale()) {
                return;
            }

            $currentStatus = $obligation->getStatus();
            $isCurrentlyEarning = in_array($currentStatus, self::EARNING_STATUSES, true);
            $wasEarning = $previousStatus !== null
                && $previousStatus !== $currentStatus
                && in_array($previousStatus, self::EARNING_STATUSES, true);

            $createdDate = $obligation->getCreatedDate();
            if (!$createdDate) {
                return;
            }

            $dayValue = $createdDate->format('Y-m-d');
            $monthValue = $createdDate->format('Y-m');
            $value = $obligation->getValue();

            // Determine the delta to apply.
            if ($isCreate && $isCurrentlyEarning) {
                // New obligation that lands directly in an earning status: add value.
                $this->addToPeriods($obligation, $dayValue, $monthValue, $value);
                return;
            }

            if (!$isCreate && $previousStatus !== null && $previousStatus !== $currentStatus) {
                if ($wasEarning && !$isCurrentlyEarning) {
                    // Transitioned out of earning (e.g., approved → rejected): subtract value.
                    $this->addToPeriods($obligation, $dayValue, $monthValue, -$value);
                } elseif (!$wasEarning && $isCurrentlyEarning) {
                    // Transitioned into earning (e.g., draft → approved, approved → complete): add value.
                    $this->addToPeriods($obligation, $dayValue, $monthValue, $value);
                }
                // If both were earning statuses (approved → complete), no change needed.
            }
        } catch (RecordNotFoundException $e) {
            // Obligation has already been deleted; nothing to apply a delta to.
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * Adds a delta to the obligation's day and month once its change is saved.
     */
    protected function addToPeriods(Obligation $obligation, string $dayValue, string $monthValue, int $delta): void
    {
        $collaboratorId = $obligation->getCollaboratorId();
        $currency = $obligation->getAwardType();

        $this->rollups->afterSave(function () use ($collaboratorId, $currency, $dayValue, $monthValue, $delta): void {
            $this->applyDelta($collaboratorId, $currency, 'day', $dayValue, $delta);
            $this->applyDelta($collaboratorId, $currency, 'month', $monthValue, $delta);
        });
    }

    /**
     * Apply a delta (positive or negative) to a period's total.
     *
     * @param int $collaboratorId
     * @param string $currency
     * @param string $periodType 'day' or 'month'
     * @param string $periodValue e.g., '2024-01-15' or '2024-01'
     * @param int $delta Amount to add (positive) or subtract (negative)
     * @return void
     */
    protected function applyDelta(
        int $collaboratorId,
        string $currency,
        string $periodType,
        string $periodValue,
        int $delta
    ): void {
        try {
            $period = $this->findPeriod($collaboratorId, $currency, $periodType, $periodValue);

            if ($period === null) {
                // Only create a new record when adding value.
                if ($delta <= 0) {
                    return;
                }

                try {
                    $this->earningsDatastore->create([
                        'collaboratorId' => $collaboratorId,
                        'currency' => $currency,
                        'periodType' => $periodType,
                        'periodValue' => $periodValue,
                        'totalValue' => $delta,
                    ]);

                    return;
                } catch (DatastoreErrorException $e) {
                    if (!$e instanceof DuplicateEntryException && !DuplicateKeyError::matches($e)) {
                        throw $e;
                    }
                }

                // Another request created the period between the look and the
                // insert. Its row is there now, so this delta is added to it.
                // Logging the duplicate and stopping left the total short.
                $period = $this->findPeriod($collaboratorId, $currency, $periodType, $periodValue);

                if ($period === null) {
                    throw new DatastoreErrorException('The earnings period could not be read back after a duplicate-key error.');
                }
            }

            // Added in the database and floored at zero there. Reading the
            // total, adding here and writing it back lost one of two changes
            // that arrived together.
            $this->earningsDatastore->increment($period->getId(), 'totalValue', $delta, true);
        } catch (DatastoreErrorException $e) {
            $this->logger->logException($e);
        }
    }

    /**
     * @throws DatastoreErrorException
     */
    protected function findPeriod(int $collaboratorId, string $currency, string $periodType, string $periodValue): ?CollaboratorEarningsPeriod
    {
        $periods = $this->earningsDatastore->andWhere([
            ['column' => 'collaboratorId', 'operator' => '=', 'value' => $collaboratorId],
            ['column' => 'currency', 'operator' => '=', 'value' => $currency],
            ['column' => 'periodType', 'operator' => '=', 'value' => $periodType],
            ['column' => 'periodValue', 'operator' => '=', 'value' => $periodValue],
        ]);

        $period = $periods[0] ?? null;

        return $period instanceof CollaboratorEarningsPeriod ? $period : null;
    }
}
