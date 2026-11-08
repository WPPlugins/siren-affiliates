<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * Fired when a collaborator is removed from a program.
 *
 * @see \Siren\Collaborators\Rest\Service\CollaboratorBulkAction
 */
final class CollaboratorRemovedFromProgram implements Event
{
    public function __construct(
        protected readonly int $collaboratorId,
        protected readonly int $programId,
        protected readonly ?int $actorId = null
    ) {
    }

    /**
     * Returns the collaborator ID.
     *
     * @return int
     */
    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    /**
     * Returns the program ID.
     *
     * @return int
     */
    public function getProgramId(): int
    {
        return $this->programId;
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
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'collaborator_removed_from_program';
    }
}
