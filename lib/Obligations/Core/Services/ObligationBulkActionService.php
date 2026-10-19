<?php

namespace Siren\Obligations\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Core\Service\Services\StatusBulkActionService;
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
     * Status-writing actions, mapped to the status value they write.
     */
    private const ACTION_STATUS_MAP = [
        'approve' => ObligationStatuses::Approved,
        'reject' => ObligationStatuses::Rejected,
        'markPending' => ObligationStatuses::Pending,
        'markComplete' => ObligationStatuses::Complete,
        'delete' => ObligationStatuses::Deleted,
    ];

    protected ObligationDatastore $datastore;
    protected ObligationStatusBroadcaster $broadcaster;
    protected StatusBulkActionService $statusBulkActions;
    protected LoggerStrategy $logger;

    public function __construct(
        ObligationDatastore $datastore,
        ObligationStatusBroadcaster $broadcaster,
        StatusBulkActionService $statusBulkActions,
        LoggerStrategy $logger
    ) {
        $this->datastore = $datastore;
        $this->broadcaster = $broadcaster;
        $this->statusBulkActions = $statusBulkActions;
        $this->logger = $logger;
    }

    /**
     * Applies a bulk action to the given obligation ids and returns the number
     * of records changed.
     *
     * `permanent_delete` hard-deletes through the shared bulk service. Any other
     * action writes the status mapped in self::ACTION_STATUS_MAP and broadcasts
     * the transition per record. An action in neither is a no-op (upstream
     * validation should prevent it). Missing records are skipped silently and
     * datastore errors are logged so the remaining records still process.
     *
     * @param array<int|string> $ids
     * @return int Number of records changed.
     */
    public function apply(string $action, array $ids): int
    {
        if ($action === self::PERMANENT_DELETE) {
            return $this->statusBulkActions->apply($this->datastore, $action, $ids, []);
        }

        $status = self::ACTION_STATUS_MAP[$action] ?? null;
        if ($status === null) {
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

                $this->datastore->update($obligationId, ['status' => $status]);
                $affected++;

                $this->broadcaster->broadcastIfChanged($obligationId, $status, $previousStatus);
            } catch (RecordNotFoundException $e) {
                // Skip records that no longer exist.
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }

        return $affected;
    }
}
