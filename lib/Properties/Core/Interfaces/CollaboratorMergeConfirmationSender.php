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
     */
    public function send(Collaborator $into, int $storeCollaboratorId, int $propertyId): InviteOutcome;
}
