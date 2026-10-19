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
        protected readonly int $programId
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
     * @inheritDoc
     */
    public static function getId(): string
    {
        return 'collaborator_removed_from_program';
    }
}
