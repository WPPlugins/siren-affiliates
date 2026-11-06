<?php

namespace Siren\Properties\Core\Interfaces;

use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\InviteOutcome;

/**
 * Tells a collaborator a store's move brought to Siren Cloud that the
 * store's affiliate program now runs there, and links them to set up their
 * login.
 *
 * It is for someone who already works with the store, so it never reads as
 * an invitation to join. Its link is the one the collaborator invite
 * carries, so setting up a login works the same way. Implementations never
 * throw.
 */
interface MovedCollaboratorEmailSender
{
    /**
     * @param Collaborator $collaborator The record the store's migration brought.
     * @param int $propertyId The store that moved.
     * @param string|null $deliveryKey Names the delivery, so another try under the same key reaches the person once. Null makes this send its own delivery.
     */
    public function send(Collaborator $collaborator, int $propertyId, ?string $deliveryKey = null): InviteOutcome;
}
