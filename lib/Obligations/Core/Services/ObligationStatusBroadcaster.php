<?php

namespace Siren\Obligations\Core\Services;

use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Core\Core\Services\CurrentMemberId;
use Siren\Obligations\Core\Events\ObligationStatusChanged;

/**
 * Broadcasts {@see ObligationStatusChanged} when an obligation actually
 * transitions from one status to another. Centralises the "did the status
 * move?" decision so the five sites that update obligation status (the
 * REST update endpoint, the bulk-action endpoint, and the three internal
 * handlers in Conversions / Distributions / Incentives) all share one
 * implementation. Stateless and side-effect-free except for the broadcast.
 *
 * @see \Siren\Obligations\Rest\Service\UpdateObligation
 * @see \Siren\Obligations\Rest\Service\ObligationBulkAction
 * @see \Siren\Conversions\Engine\Core\Listeners\MarkObligationsAsApproved
 * @see \Siren\Distributions\Engine\Core\Handlers\MarkAllocationObligationAsApproved
 * @see \Siren\Incentives\Engine\Core\Handlers\RejectObligations
 */
class ObligationStatusBroadcaster
{
    protected EventStrategy $events;

    public function __construct(EventStrategy $events, protected ?CurrentMemberId $member = null)
    {
        $this->events = $events;
    }

    /**
     * Broadcasts {@see ObligationStatusChanged} only when the previous
     * status is known and differs from the new status. A null previous
     * status (snapshot failed, or the caller couldn't capture one) is
     * treated as "no transition to report" and the broadcast is skipped.
     *
     * @param int $obligationId
     * @param string $newStatus
     * @param string|null $previousStatus
     * @param string|null $why Why the engine made the change, when it knows ({@see ObligationStatusChanged::getWhy()}).
     * @return void
     */
    public function broadcastIfChanged(int $obligationId, string $newStatus, ?string $previousStatus, ?int $actorId = null, ?string $why = null): void
    {
        if ($previousStatus === null || $previousStatus === $newStatus) {
            return;
        }

        $this->events->broadcast(new ObligationStatusChanged($obligationId, $newStatus, $previousStatus, $actorId, $why));
    }

    /**
     * Broadcasts the change a person asked for, with that member on the event
     * so the activity note names them. Used by the REST actions only. The
     * engine calls {@see broadcastIfChanged()} with the member its own event
     * carries, such as the one who approved or rejected the conversion, or
     * with none, and the note then reads "the system".
     */
    public function broadcastIfChangedByMember(int $obligationId, string $newStatus, ?string $previousStatus): void
    {
        $this->broadcastIfChanged($obligationId, $newStatus, $previousStatus, $this->member?->get());
    }
}
