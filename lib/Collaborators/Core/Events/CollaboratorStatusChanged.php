<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Fired when a collaborator's status is changed via a bulk action.
 *
 * Carries the collaborator ID and the new status so downstream listeners
 * can look up the entity and create activity notes.
 *
 * @see \Siren\Collaborators\Rest\Service\CollaboratorBulkAction
 */
class CollaboratorStatusChanged implements Event
{
    protected int $collaboratorId;
    protected string $newStatus;

    /**
     * @param int $collaboratorId The ID of the collaborator that changed status.
     * @param string $newStatus The new status value that was applied.
     */
    public function __construct(int $collaboratorId, string $newStatus)
    {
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
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'collaborator_status_changed';
    }
}
