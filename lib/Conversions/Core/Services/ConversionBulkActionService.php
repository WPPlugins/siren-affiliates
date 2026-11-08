<?php

namespace Siren\Conversions\Core\Services;

use Siren\Core\Core\Exceptions\DeletionBlockedException;
use Siren\Core\Core\Models\PermanentDeletePolicy;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Events\ConversionPending;
use Siren\Conversions\Core\Models\Conversion;
use Siren\Core\Service\Services\StatusBulkActionService;

/**
 * Owns the action branching behind `POST /conversions/bulk`, so the REST
 * controller only reads params, calls this once, and shapes the JSON envelope.
 *
 * A conversion status change is not always a plain column write: approving must
 * approve each draft obligation, rejecting must reject it, and moving
 * back to pending must demote it off the payable pool. Those transitions are
 * owned by {@see ConversionApproveService}, {@see ConversionRejectService}, and
 * the {@see ConversionPending} broadcast respectively — the same transition
 * vocabulary the singular {@see ConversionUpdateService} routes through. The
 * plain-status (`delete` -> `deleted`) and hard-delete (`permanent_delete`)
 * portions defer to the shared {@see StatusBulkActionService} loop so the
 * per-record error semantics stay identical to every other bulk controller.
 *
 * @see \Siren\Conversions\Rest\Service\ConversionBulkAction
 * @see \Siren\Conversions\Core\Services\ConversionUpdateService
 */
class ConversionBulkActionService
{
    /**
     * Plain-status actions handled by {@see StatusBulkActionService}: action name
     * => status value written to the `status` column. `approve`, `reject`, and
     * `markPending` carry obligation side-effects and are routed separately.
     */
    private const STATUS_ACTIONS = [
        'delete' => 'deleted',
    ];

    protected ConversionDatastore $conversions;
    protected ConversionApproveService $approveService;
    protected ConversionRejectService $rejectService;
    protected StatusBulkActionService $statusBulkActionService;
    protected EventStrategy $event;
    protected LoggerStrategy $logger;

    public function __construct(
        ConversionDatastore      $conversions,
        ConversionApproveService $approveService,
        ConversionRejectService  $rejectService,
        StatusBulkActionService  $statusBulkActionService,
        EventStrategy            $event,
        LoggerStrategy           $logger
    ) {
        $this->conversions = $conversions;
        $this->approveService = $approveService;
        $this->rejectService = $rejectService;
        $this->statusBulkActionService = $statusBulkActionService;
        $this->event = $event;
        $this->logger = $logger;
    }

    /**
     * Runs the requested bulk action over the given ids and reports how many
     * records were affected. Returns null for an unrecognized action so the
     * controller can map it to a 400 (validation upstream should prevent it).
     *
     * @param array<int|string> $ids
     * @return int|null Affected-record count, or null when the action is invalid.
     * @throws DeletionBlockedException When a permanent delete is refused.
     */
    public function apply(string $action, array $ids): ?int
    {
        switch ($action) {
            case 'approve':
                return $this->approve($ids);
            case 'reject':
                return $this->reject($ids);
            case 'markPending':
                return $this->markPending($ids);
            case 'delete':
                return $this->statusBulkActionService->apply(
                    $this->conversions,
                    $action,
                    $ids,
                    self::STATUS_ACTIONS,
                    []
                );
            case 'permanent_delete':
                return $this->statusBulkActionService->apply(
                    $this->conversions,
                    $action,
                    $ids,
                    self::STATUS_ACTIONS,
                    ['permanent_delete'],
                    // Only conversions already in the trash are deleted for
                    // good, and none whose reward still exists.
                    new PermanentDeletePolicy('conversion', [self::STATUS_ACTIONS['delete']], Conversion::class)
                );
            default:
                return null;
        }
    }

    /**
     * Approve delegates to {@see ConversionApproveService} so the obligation
     * transition chain (ConversionApproved -> MarkObligationsAsApproved) stays
     * owned in one place. Affected reflects the number of records found; the
     * service is called only when at least one was resolved.
     *
     * @param array<int|string> $ids
     */
    private function approve(array $ids): int
    {
        $conversions = $this->fetch($ids);
        if (empty($conversions)) {
            return 0;
        }

        $this->approveService->approveConversionsByMember(...$conversions);

        return count($conversions);
    }

    /**
     * Reject delegates to {@see ConversionRejectService}, whose return value is
     * the number of records whose ConversionRejected broadcast succeeded — a
     * partially-successful batch reports the state transitions that actually
     * landed, not merely the records found.
     *
     * @param array<int|string> $ids
     */
    private function reject(array $ids): int
    {
        $conversions = $this->fetch($ids);
        if (empty($conversions)) {
            return 0;
        }

        return $this->rejectService->rejectConversionsByMember(...$conversions);
    }

    /**
     * markPending is an "un-approval": each conversion is written back to
     * `pending` and a {@see ConversionPending} broadcast demotes its linked
     * obligation off the payable pool (DemoteObligationOnConversionPending).
     * The broadcast rides inside the same try as the update, so it fires only
     * for records that actually transitioned; missing records are skipped and
     * datastore errors logged, matching the shared bulk-loop semantics.
     *
     * @param array<int|string> $ids
     */
    private function markPending(array $ids): int
    {
        $affected = 0;
        foreach ($ids as $id) {
            try {
                $this->conversions->update((int) $id, ['status' => 'pending']);
                $affected++;
                $this->event->broadcast(new ConversionPending((int) $id));
            } catch (RecordNotFoundException $e) {
                // Skip non-existent records silently.
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
                // Continue processing other records.
            }
        }

        return $affected;
    }

    /**
     * Loads the conversion models for the approve/reject services, skipping
     * missing records silently and logging datastore errors while continuing —
     * the same tolerance the controller applied before the extraction.
     *
     * @param array<int|string> $ids
     * @return Conversion[]
     */
    private function fetch(array $ids): array
    {
        $conversions = [];
        foreach ($ids as $id) {
            try {
                $model = $this->conversions->find((int) $id);
                if ($model instanceof Conversion) {
                    $conversions[] = $model;
                }
            } catch (RecordNotFoundException $e) {
                // Skip non-existent records.
            } catch (DatastoreErrorException $e) {
                $this->logger->logException($e);
            }
        }

        return $conversions;
    }
}
