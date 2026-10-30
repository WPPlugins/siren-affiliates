<?php

namespace Siren\Customers\Core\Events;

use Siren\Vendor\PHPNomad\Events\Interfaces\Event;

/**
 * A merchant unlinked a customer from a collaborator. The collaborator stops
 * earning on the customer's later sales.
 *
 * It names the customer by id only, never by name or email.
 */
final class CustomerUnlinkedFromCollaborator implements Event
{
    public function __construct(
        private readonly int $customerId,
        private readonly int $collaboratorId,
        private readonly ?int $actorId = null
    ) {
    }

    public function getCustomerId(): int
    {
        return $this->customerId;
    }

    public function getCollaboratorId(): int
    {
        return $this->collaboratorId;
    }

    /**
     * The member who made the change, or null for Siren itself.
     */
    public function getActorId(): ?int
    {
        return $this->actorId;
    }

    public static function getId(): string
    {
        return 'customer_unlinked_from_collaborator';
    }
}
