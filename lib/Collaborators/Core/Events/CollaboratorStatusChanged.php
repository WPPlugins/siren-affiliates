<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Fired for each collaborator whose status a bulk action actually changed.
 *
 * Carries the collaborator ID, the status it moved to, the status it held
 * before, and the member who asked, so downstream listeners can create
 * activity notes that say what changed and who changed it. A collaborator the
 * action skipped, or already held the status, has no event.
 *
 * @see \Siren\Collaborators\Rest\Service\CollaboratorBulkAction
 */
class CollaboratorStatusChanged implements Event
{
    protected int $collaboratorId;
    protected string $newStatus;
    protected readonly ?string $previousStatus;
    protected readonly ?int $actorId;

    /**
     * @param int $collaboratorId The ID of the collaborator that changed status.
     * @param string $newStatus The new status value that was applied.
     * @param string|null $previousStatus The status it held before, when known.
     * @param int|null $actorId The member who asked for the change, or null when no person did.
     */
    public function __construct(int $collaboratorId, string $newStatus, ?string $previousStatus = null, ?int $actorId = null)
    {
        $this->previousStatus = $previousStatus;
        $this->actorId = $actorId;
        $this->collaboratorId = $collaboratorId;
        $this->newStatus = $newStatus;
    }

    /**
     * Returns the ID of the collaborator that changed status.
     *
     * @return int
     */
    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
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
     * Returns the status before the change, or null when it was not known.
     */
    public function getPreviousStatus(): ?string
    {
        return $this->previousStatus;
    }

    /**
     * The member who started the change, or null when no person did.
     */
    public function getActorId(): ?int
    {
        return $this->actorId;
    }

    /**
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'collaborator_status_changed';
    }
}
