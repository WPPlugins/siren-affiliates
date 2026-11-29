<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A collaborator was taken out of a distributor, as
 * {@see CollaboratorRemovedFromProgram} is for a program. It fires for each
 * distributor an action removes them from, whatever the collaborator's
 * status. Their score in an open period stays and pays at close.
 *
 * @see \Siren\Collaborators\Core\Services\CollaboratorLeaves Raises it.
 */
final class CollaboratorRemovedFromDistributor implements Event
{
    /**
     * @param int|null $actorId The member who removed them, or null when no member did.
     */
    public function __construct(
        public readonly int $collaboratorId,
        public readonly int $distributorId,
        public readonly ?int $actorId = null
    ) {
    }

    public static function getId(): string
    {
        return 'collaborator_removed_from_distributor';
    }
}
