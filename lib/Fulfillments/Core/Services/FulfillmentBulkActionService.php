<?php

namespace Siren\Fulfillments\Core\Services;

use Siren\Core\Core\Exceptions\DeletionBlockedException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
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
 * The `delete` action is a permanent delete. It is handed to
 * {@see FulfillmentDeletionService}, which refuses a fulfillment that holds a
 * paid payout and undoes the unpaid payouts of the ones it removes.
 *
 * @see \Siren\Fulfillments\Rest\Service\FulfillmentBulkAction
 */
class FulfillmentBulkActionService
{
    /**
     * Status-changing actions mapped to the status they write. `delete` is not
     * listed here — it is a hard delete handled by the deletion service.
     */
    private const ACTION_STATUS_MAP = [
        'process' => 'processing',
        'complete' => 'complete',
        'fail' => 'failed',
    ];

    protected FulfillmentDatastore $fulfillments;
    protected FulfillmentDeletionService $deletionService;

    public function __construct(
        FulfillmentDatastore    $fulfillments,
        FulfillmentDeletionService $deletionService
    ) {
        $this->deletionService = $deletionService;
        $this->fulfillments = $fulfillments;
    }

    /**
     * Applies a bulk action to the given fulfillment ids, returning the number of
     * records actually changed.
     *
     * `delete` hard-deletes through the deletion service. A status-changing action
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
            return $this->delete($ids);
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
     * Permanently deletes the given fulfillments, or none of them.
     *
     * Every fulfillment is checked first. If one is not failed yet, or holds
     * a paid payout, nothing is deleted and the refusal says which one.
     *
     * @param array<int|string> $ids
     * @return int Number of fulfillments deleted.
     * @throws DeletionBlockedException When any fulfillment may not be deleted.
     */
    protected function delete(array $ids): int
    {
        $deletable = [];
        $refusals = [];

        foreach ($ids as $id) {
            try {
                $this->deletionService->assertDeletable((int) $id);
                $deletable[] = (int) $id;
            } catch (DeletionBlockedException $e) {
                $refusals[] = $e->getMessage();
            } catch (RecordNotFoundException $e) {
                // Skip non-existent records.
            } catch (DatastoreErrorException $e) {
                // Skip records that can't be read.
            }
        }

        if ($refusals !== []) {
            throw new DeletionBlockedException(\esc_html('Nothing was deleted. ' . implode(' ', $refusals)));
        }

        $affected = 0;
        foreach ($deletable as $id) {
            try {
                $this->deletionService->delete($id);
                $affected++;
            } catch (RecordNotFoundException $e) {
                // Deleted by someone else in the meantime.
            } catch (DatastoreErrorException $e) {
                // Skip records that can't be deleted.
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
