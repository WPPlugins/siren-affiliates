<?php

namespace Siren\Properties\Service\Senders;

use Siren\Collaborators\Core\Models\Collaborator;
use Siren\Collaborators\Core\Models\InviteOutcome;
use Siren\Properties\Core\Interfaces\MovedCollaboratorEmailSender;

/**
 * The answer on a platform that sends no move emails. Only Siren Cloud
 * imports a store's migration, so only Cloud binds a real sender.
 */
class UnavailableMovedCollaboratorEmailSender implements MovedCollaboratorEmailSender
{
    public function send(Collaborator $collaborator, int $propertyId, ?string $deliveryKey = null): InviteOutcome
    {
        return InviteOutcome::failed('This platform sends no move emails.');
    }
}
