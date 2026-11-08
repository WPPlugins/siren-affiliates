<?php

namespace Siren\Obligations\Core\Services;


use Siren\Core\Core\Exceptions\DeletionBlockedException;
use Siren\Core\Core\Models\PermanentDeletePolicy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Service\Services\StatusBulkActionService;
use Siren\Fulfillments\Core\Services\UnsentPayoutService;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore;
use Siren\Obligations\Core\Enums\ObligationStatuses;
use Siren\Obligations\Core\Models\Obligation;

/**
 * Owns the "bulk action over a set of obligations" operation, including the fact
 * that a status change is a transition to report, not just a column write.
 *
 * A plain hard-delete is delegated to the shared {@see StatusBulkActionService},
 * which owns the generic iterate/try-catch/count loop every bulk controller
 * shares. A status change, however, carries a side-effect the generic loop
 * cannot: each record's pre-update status must be captured so the obligation
 * transition can be broadcast per-record via {@see ObligationStatusBroadcaster}.
 * The bulk request's own {@see \Siren\Obligations\Service\Rest\Events\ObligationActionEvent}
 * fires once for the whole batch, so it cannot carry per-record previous status.
 *
 * Centralizing this keeps the decision out of the REST controller (which should
 * only translate a request into this call and build the JSON envelope) and out
 * of any other caller that needs to bulk-update obligations.
 *
 * @see \Siren\Obligations\Rest\Service\ObligationBulkAction
 */
class ObligationBulkActionService
{
    /**
     * Action name that hard-deletes records rather than writing a status.
     */
    private const PERMANENT_DELETE = 'permanent_delete';

    /**
     * Statuses that count as "in the trash" for an obligation. The bulk
     * `delete` action writes `deleted` and the single DELETE route writes
     * `cancelled`, so both are accepted.
     */
    public const TRASHED_STATUSES = ['deleted', 'cancelled'];

    /**
     * Actions whose status depends on the obligation they act on, see
     * self::statusFor().
     */
    private const APPROVE = 'approve';
    private const RESTORE = 'restore';

    /**
     * Status-writing actions, mapped to the status value they write.
     */
    private const ACTION_STATUS_MAP = [
        'reject' => ObligationStatuses::Rejected,
        'markComplete' => ObligationStatuses::Complete,
        'delete' => ObligationStatuses::Deleted,
    ];

    protected ObligationDatastore $datastore;
    protected ObligationStatusBroadcaster $broadcaster;
    protected StatusBulkActionService $statusBulkActions;
    protected UnsentPayoutService $unsentPayouts;
    protected LoggerStrategy $logger;
    protected SupersededObligations $superseded;

    public function __construct(
        ObligationDatastore $datastore,
        ObligationStatusBroadcaster $broadcaster,
        StatusBulkActionService $statusBulkActions,
        LoggerStrategy $logger,
        SupersededObligations $superseded,
        UnsentPayoutService $unsentPayouts
    ) {
        $this->superseded = $superseded;
        $this->datastore = $datastore;
        $this->broadcaster = $broadcaster;
        $this->statusBulkActions = $statusBulkActions;
        $this->unsentPayouts = $unsentPayouts;
        $this->logger = $logger;
    }

    /**
     * Applies a bulk action to the given obligation ids and returns the number
     * of records changed.
     *
     * `permanent_delete` hard-deletes through the shared bulk service. Any other
     * action writes the status mapped in self::ACTION_STATUS_MAP and broadcasts
     * the transition per record. Reject first releases a complete obligation
     * from a payout that has not been sent, and leaves processing or paid
     * payouts unchanged. `approve` and `restore` skip an obligation they must
     * not change, see self::statusFor(). An action in none of these is a no-op
     * (upstream validation should prevent it). Missing records are skipped
     * silently and datastore errors are logged so the remaining records still
     * process.
     *
     * @param array<int|string> $ids
     * @return int Number of records changed.
     * @throws DeletionBlockedException When a permanent delete is refused.
     */
    public function apply(string $action, array $ids): int
    {
        if ($action === self::PERMANENT_DELETE) {
            return $this->statusBulkActions->apply(
                $this->datastore,
                $action,
                $ids,
                [],
                [self::PERMANENT_DELETE],
                // Only trashed or cancelled obligations go, and none that a
                // payout still includes.
                new PermanentDeletePolicy('obligation', self::TRASHED_STATUSES, Obligation::class)
            );
        }

        if (!isset(self::ACTION_STATUS_MAP[$action]) && !in_array($action, [self::APPROVE, self::RESTORE], true)) {
            return 0;
        }

        $affected = 0;
        foreach ($ids as $id) {
            try {
                $obligationId = (int) $id;

                // Capture pre-update status so the transition can be broadcast
                // for reporting listeners; the batch's ObligationActionEvent
                // fires once and cannot carry per-record previous status.
                $existing = $this->datastore->find($obligationId);
                $previousStatus = $existing instanceof Obligation ? $existing->getStatus() : null;

                $status = $this->statusFor($action, $existing instanceof Obligation ? $existing : null);
                if ($status === null) {
                    continue;
                }

                // An obligation replaced after its sale changed is never made
                // payable again. See SupersededObligations.
                if ($existing instanceof Obligation && !$this->superseded->mayBecome($existing, $status)) {
                    continue;
                }

                $attributes = ['status' => $status];

                if ($action === 'reject' && $existing instanceof Obligation && $previousStatus === ObligationStatuses::Complete) {
                    // A complete obligation belongs to a payout. Take it out
                    // only while no money has moved; processing and paid
                    // payouts keep both the obligation and their value.
                    if (!$this->unsentPayouts->release($existing)) {
                        continue;
                    }

                    $attributes['payoutId'] = null;
                }

                $this->datastore->update($obligationId, $attributes);
                $affected++;

                $this->broadcaster->broadcastIfChangedByMember($obligationId, $status, $previousStatus);
            } catch (RecordNotFoundException $e) {
                // Skip records that no longer exist.
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }

        return $affected;
    }

    /**
     * The status an action gives this obligation, or null when the action
     * leaves it alone.
     *
     * Approve makes a `draft` obligation `approved`, so the next fulfillment
     * pays it, and reopens a `rejected` one as approving a rejected
     * conversion reopens the conversion. Restore takes a `deleted` obligation
     * out of the trash. Both leave an obligation that is approved already,
     * `complete` or `cancelled` as it is, and Approve leaves a `deleted` one.
     * Restore returns an obligation with a hold reason to `draft`, so restoring
     * it cannot bypass the review.
     * An obligation linked to a payout is in that payout, so Approve never
     * changes it and Restore returns it as `complete`. Nothing here can put an
     * obligation in a second payout.
     *
     * No action makes an obligation payable again once it was rejected
     * because its sale changed. See SupersededObligations.
     */
    protected function statusFor(string $action, ?Obligation $obligation): ?string
    {
        if ($action !== self::APPROVE && $action !== self::RESTORE) {
            return self::ACTION_STATUS_MAP[$action];
        }

        if ($obligation === null) {
            return null;
        }

        $inPayout = (int) $obligation->getPayoutId() !== 0;

        if ($action === self::APPROVE) {
            $approvable = in_array($obligation->getStatus(), [ObligationStatuses::Draft, ObligationStatuses::Rejected], true);

            return $approvable && !$inPayout ? ObligationStatuses::Approved : null;
        }

        if ($obligation->getStatus() !== ObligationStatuses::Deleted) {
            return null;
        }

        if ($inPayout) {
            return ObligationStatuses::Complete;
        }

        return $obligation->getHoldReason() !== null
            ? ObligationStatuses::Draft
            : ObligationStatuses::Approved;
    }
}
