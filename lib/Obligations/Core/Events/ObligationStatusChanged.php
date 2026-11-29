<?php

namespace Siren\Obligations\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Fired whenever an obligation's status transitions from one value to another.
 *
 * Carries the obligation ID, the new status, and (when known) the previous
 * status so downstream listeners can react to the transition. Both the REST
 * surface and the internal handlers that bulk-transition obligations
 * broadcast this event through the shared
 * {@see \Siren\Obligations\Core\Services\ObligationStatusBroadcaster},
 * so listeners outside the REST surface — particularly Reporting — can stay
 * in sync regardless of which entry point caused the transition. Value-only
 * REST mutations (no status change) are signaled separately by
 * ObligationActionEvent.
 *
 * @see \Siren\Obligations\Service\Rest\Events\ObligationActionEvent
 * @see \Siren\Obligations\Rest\Service\UpdateObligation
 * @see \Siren\Obligations\Rest\Service\ObligationBulkAction
 * @see \Siren\Conversions\Engine\Core\Listeners\MarkObligationsAsApproved
 * @see \Siren\Incentives\Engine\Core\Handlers\RejectObligations
 * @see \Siren\Distributions\Engine\Core\Handlers\MarkAllocationObligationAsApproved
 */
class ObligationStatusChanged implements Event
{
    protected readonly int $obligationId;
    protected readonly string $newStatus;
    protected readonly ?string $previousStatus;
    protected readonly ?int $actorId;
    protected readonly ?string $why;

    /** Why: the collaborator was turned away before they were ever active. */
    public const WHY_COLLABORATOR_NEVER_ACTIVE = 'collaborator_never_active';

    /**
     * @param int $obligationId The ID of the obligation that changed status.
     * @param string $newStatus The new status value that was applied.
     * @param string|null $previousStatus The status the obligation held before this change, when known.
     * @param int|null $actorId The member who made the change, or null when the engine did.
     * @param string|null $why Why the engine made the change, when the change itself knows, such as
     *                         {@see self::WHY_COLLABORATOR_NEVER_ACTIVE}. Null leaves the note to work it out.
     */
    public function __construct(int $obligationId, string $newStatus, ?string $previousStatus = null, ?int $actorId = null, ?string $why = null)
    {
        $this->why = $why;
        $this->actorId = $actorId;
        $this->obligationId = $obligationId;
        $this->newStatus = $newStatus;
        $this->previousStatus = $previousStatus;
    }

    /**
     * Why the engine made the change, when the change itself knows.
     */
    public function getWhy(): ?string
    {
        return $this->why;
    }

    /**
     * Returns the ID of the obligation that changed status.
     *
     * @return int
     */
    public function getObligationId(): int
    {
        return $this->obligationId;
    }

    /**
     * The member who started the change, or null when the engine did.
     * A note names this member, never whoever happens to be signed in.
     */
    public function getActorId(): ?int
    {
        return $this->actorId;
    }

    /**
     * Returns the new status value.
     *
     * @return string
     */
    public function getNewStatus(): string
    {
        return $this->newStatus;
    }

    /**
     * Returns the obligation's status prior to this change, if known.
     *
     * @return string|null Previous status, or null if the broadcaster did not capture it.
     */
    public function getPreviousStatus(): ?string
    {
        return $this->previousStatus;
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'obligation_status_changed';
    }
}
