<?php

namespace Siren\Properties\Core\Interfaces;

use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\InviteOutcome;

/**
 * Asks a person to confirm that a store's record of them should merge into
 * the collaborator they already are in the organization.
 *
 * The email goes to the existing collaborator's address, so only the person
 * who controls it can agree. Implementations never throw.
 */
interface CollaboratorMergeConfirmationSender
{
    /**
     * @param Collaborator $into The collaborator the person already is.
     * @param int $storeCollaboratorId The store's record that waits to merge.
     * @param int $propertyId The store whose record it is.
     * @param string|null $deliveryKey Names the delivery, so another try under the same key reaches the person once. Null makes this send its own delivery.
     */
    public function send(Collaborator $into, int $storeCollaboratorId, int $propertyId, ?string $deliveryKey = null): InviteOutcome;
}
