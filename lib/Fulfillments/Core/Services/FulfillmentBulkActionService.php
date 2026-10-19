<?php

namespace Siren\Fulfillments\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Core\Service\Services\StatusBulkActionService;
use Siren\Fulfillments\Core\Datastores\Fulfillment\Interfaces\FulfillmentDatastore;
use Siren\Fulfillments\Core\Models\Fulfillment;

/**
 * Owns the "apply a bulk action to a set of fulfillments" operation, including
 * the fact that a status change is not an unconditional column write but a
 * state-machine transition that some records are not eligible for.
 *
 * A fulfillment moves pending → processing → complete, and may fail out of
 * pending or processing. A bulk request names one action for the whole batch, so
 * each record must be checked against its current status before the write: a
 * record that cannot make the transition is left untouched rather than forced
 * into an illegal state. That gate ({@see self::canTransition()}) is the
 * interesting part, and it belongs here rather than in the REST controller (which
 * should only translate the request into this call and shape the response) or in
 * any other caller that needs to bulk-transition fulfillments.
 *
 * The plain `delete` action carries no such gate, so it is delegated to the
 * shared {@see StatusBulkActionService} loop like every other bulk controller.
 *
 * @see \Siren\Fulfillments\Rest\Service\FulfillmentBulkAction
 */
class FulfillmentBulkActionService
{
    /**
     * Status-changing actions mapped to the status they write. `delete` is not
     * listed here — it is a hard delete handled by the shared service.
     */
    private const ACTION_STATUS_MAP = [
        'process' => 'processing',
        'complete' => 'complete',
        'fail' => 'failed',
    ];

    protected FulfillmentDatastore $fulfillments;
    protected StatusBulkActionService $statusBulkActions;

    public function __construct(
        FulfillmentDatastore    $fulfillments,
        StatusBulkActionService $statusBulkActions
    ) {
        $this->fulfillments = $fulfillments;
        $this->statusBulkActions = $statusBulkActions;
    }

    /**
     * Applies a bulk action to the given fulfillment ids, returning the number of
     * records actually changed.
     *
     * `delete` hard-deletes through the shared loop. A status-changing action
     * loads each record and only writes when {@see self::canTransition()} allows
     * the move from its current status; records that fail the gate are skipped and
     * do not count as affected. Missing records and per-record datastore errors
     * are tolerated so a partially-valid batch still reports what it changed.
     *
     * @param array<int|string> $ids
     * @return int Number of records changed.
     */
    public function apply(string $action, array $ids): int
    {
        if ($action === 'delete') {
            // Plain hard-delete: no transition gate, so reuse the shared loop.
            return $this->statusBulkActions->apply($this->fulfillments, 'delete', $ids, [], ['delete']);
        }

        $newStatus = self::ACTION_STATUS_MAP[$action] ?? null;
        if ($newStatus === null) {
            return 0;
        }

        $affected = 0;
        foreach ($ids as $id) {
            try {
                $fulfillment = $this->fulfillments->find((int) $id);

                // Only write when the state machine permits the move; an
                // ineligible record is silently skipped, exactly as before.
                if ($fulfillment instanceof Fulfillment && $this->canTransition($fulfillment->getStatus(), $action)) {
                    $this->fulfillments->update((int) $id, ['status' => $newStatus]);
                    $affected++;
                }
            } catch (RecordNotFoundException $e) {
                // Skip non-existent records.
            } catch (DatastoreErrorException $e) {
                // Skip records that can't be updated.
            }
        }

        return $affected;
    }

    /**
     * Checks whether the given action is a legal transition out of the record's
     * current status.
     *
     * @param string $currentStatus The current fulfillment status.
     * @param string $action        The action being performed.
     * @return bool True if the transition is allowed.
     */
    protected function canTransition(string $currentStatus, string $action): bool
    {
        return match ($action) {
            'process' => $currentStatus === 'pending',
            'complete' => $currentStatus === 'processing',
            'fail' => in_array($currentStatus, ['pending', 'processing']),
            default => false,
        };
    }
}
