<?php

namespace Siren\Properties\Service\Senders;

use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\InviteOutcome;
use Siren\Properties\Core\Interfaces\CollaboratorMergeConfirmationSender;

/**
 * The answer on a platform that sends no merge confirmations. Only Siren
 * Cloud imports a store's migration, so only Cloud binds a real sender.
 */
class UnavailableCollaboratorMergeConfirmationSender implements CollaboratorMergeConfirmationSender
{
    public function send(Collaborator $into, int $storeCollaboratorId, int $propertyId, ?string $deliveryKey = null): InviteOutcome
    {
        return InviteOutcome::failed('This platform sends no merge confirmations.');
    }
}
