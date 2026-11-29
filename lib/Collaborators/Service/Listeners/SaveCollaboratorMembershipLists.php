<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Collaborators\Service\Rest\Events\CollaboratorActionEvent;
use Siren\Collaborators\Service\Rest\Listeners\CollaboratorSaveListener;
use Siren\Collaborators\Service\Services\CollaboratorMembershipLists;

/**
 * Saves the programs, distributors and groups, and every other registered
 * list, that a collaborator create or update names.
 * {@see CollaboratorMembershipLists} does the work. As a
 * {@see CollaboratorSaveListener}, it runs only for a single save, so the
 * bulk route, the list read and every other route that raises the event
 * write no membership.
 */
class SaveCollaboratorMembershipLists extends CollaboratorSaveListener
{
    public function __construct(protected CollaboratorMembershipLists $lists)
    {
    }

    /**
     * @throws \Siren\Vendor\PHPNomad\Rest\Exceptions\RestException When a list could not be saved.
     */
    protected function save(CollaboratorActionEvent $event): void
    {
        $this->lists->save($event);
    }
}
