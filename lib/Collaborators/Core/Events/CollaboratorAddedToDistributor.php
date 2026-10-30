<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A collaborator was added to a distributor, as
 * {@see CollaboratorAddedToProgram} is for a program. It fires for each
 * distributor an action adds, whatever the collaborator's status.
 *
 * @see \Siren\Collaborators\Core\Services\CollaboratorJoins Raises it.
 */
final class CollaboratorAddedToDistributor implements Event
{
    public function __construct(
        public readonly int $collaboratorId,
        public readonly int $distributorId
    ) {
    }

    public static function getId(): string
    {
        return 'collaborator_added_to_distributor';
    }
}
