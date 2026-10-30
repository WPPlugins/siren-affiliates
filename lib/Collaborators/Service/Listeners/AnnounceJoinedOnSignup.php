<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Events\CollaboratorSubmissionComplete;
use Siren\Collaborators\Core\Services\CollaboratorJoins;

/**
 * Announces the programs an existing collaborator joined by signing up
 * again through a form that adds them at once, such as Gravity Forms, Ninja
 * Forms or a connected store's form.
 *
 * A new collaborator's programs belong to their approval, and an existing
 * collaborator who signs up through Siren's own form joins when the request
 * is approved, so neither is announced here.
 *
 * @implements CanHandle<CollaboratorSubmissionComplete>
 */
class AnnounceJoinedOnSignup implements CanHandle
{
    public function __construct(protected CollaboratorJoins $joins)
    {
    }

    public function handle(Event $event): void
    {
        if ($event->created || $event->joinedProgramIds === []) {
            return;
        }

        $this->joins->announceGained($event->collaborator->getId(), $event->joinedProgramIds);
    }
}
