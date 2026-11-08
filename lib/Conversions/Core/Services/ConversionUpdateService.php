<?php

namespace Siren\Conversions\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore;
use Siren\Conversions\Core\Events\ConversionPending;
use Siren\Conversions\Core\Models\Conversion;

/**
 * Owns the "apply an update to a conversion" operation, including the fact that
 * some status changes are transitions with obligation side-effects rather than
 * plain column writes.
 *
 * A status change is not just a field write: approving a conversion must promote
 * its draft obligation to approved (so it becomes payable), rejecting must reject
 * that obligation, and moving back to pending must demote it off the payable pool.
 * Those transitions are owned by {@see ConversionApproveService},
 * {@see ConversionRejectService}, and the {@see ConversionPending} broadcast
 * respectively. Centralizing the routing here keeps that decision out of the REST
 * controller (which should only translate a request into this call and map
 * failures to HTTP) and out of any other caller that needs to update a conversion.
 *
 * @see \Siren\Conversions\Rest\Service\UpdateConversion
 * @see \Siren\Incentives\Core\Listeners\MarkObligationsAsApproved
 */
class ConversionUpdateService
{
    /**
     * Statuses whose write carries obligation side-effects, mapped to the
     * transition that performs them. A status not listed here (e.g. `expired`)
     * is a plain column write.
     */
    private const TRANSITIONS = [
        'approved' => 'approve',
        'rejected' => 'reject',
        'pending'  => 'markPending',
    ];

    protected ConversionDatastore $conversions;
    protected ConversionApproveService $approveService;
    protected ConversionRejectService $rejectService;
    protected EventStrategy $event;

    public function __construct(
        ConversionDatastore      $conversions,
        ConversionApproveService $approveService,
        ConversionRejectService  $rejectService,
        EventStrategy            $event
    ) {
        $this->conversions = $conversions;
        $this->approveService = $approveService;
        $this->rejectService = $rejectService;
        $this->event = $event;
    }

    /**
     * Applies an attribute update to a conversion, running the appropriate
     * obligation transition when the update changes status.
     *
     * Non-status fields are written first, then the status is resolved: a
     * side-effect status goes through its owning service/event, any other status
     * is written directly. An update with no attributes is a no-op (matching the
     * datastore's "nothing to update" contract).
     *
     * @param array<string, mixed> $attributes The full set of attributes to apply.
     * @throws RecordNotFoundException When the conversion does not exist.
     * @throws DatastoreErrorException On a datastore failure.
     */
    public function apply(int $id, array $attributes): void
    {
        $status = $attributes['status'] ?? null;
        unset($attributes['status']);

        // Persist any non-status field changes first, so the transition path is
        // the sole writer of status and its side-effect event fires exactly once.
        if (!empty($attributes)) {
            $this->conversions->update($id, $attributes);
        }

        if ($status === null) {
            return;
        }

        if (!isset(self::TRANSITIONS[$status])) {
            // A status with no obligation side-effects (e.g. `expired`) is a plain write.
            $this->conversions->update($id, ['status' => $status]);
            return;
        }

        switch (self::TRANSITIONS[$status]) {
            case 'approve':
                $this->approveService->approveConversionsByMember(...$this->fetch($id));
                break;
            case 'reject':
                $this->rejectService->rejectConversionsByMember(...$this->fetch($id));
                break;
            case 'markPending':
                // No dedicated service: write the status, then broadcast
                // ConversionPending so the obligation is demoted off the payable pool.
                $this->conversions->update($id, ['status' => 'pending']);
                $this->event->broadcast(new ConversionPending($id));
                break;
        }
    }

    /**
     * Loads the conversion so the approve/reject services receive a concrete
     * {@see Conversion} (the datastore's find() is typed to the base DataModel).
     * Returned as a list for spreading into the variadic service methods.
     *
     * @return Conversion[]
     * @throws RecordNotFoundException
     * @throws DatastoreErrorException
     */
    protected function fetch(int $id): array
    {
        $model = $this->conversions->find($id);

        // Narrows DataModel to Conversion for the services and guards against an
        // unexpected row shape rather than passing it downstream.
        return $model instanceof Conversion ? [$model] : [];
    }
}
