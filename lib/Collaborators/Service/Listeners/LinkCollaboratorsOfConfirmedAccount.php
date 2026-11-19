<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Service\Services\CollaboratorAccountService;
use Siren\Users\Core\Events\AccountCreatedWithConfirmedAddress;

/**
 * Links every collaborator under a new account's address, in every org, when
 * the address was proved as the account was made.
 *
 * Siren Cloud's way to map a new account. {@see AccountCreatedWithConfirmedAddress}
 * is raised only by the registration call that holds the proof, so an
 * address someone only typed in links nothing here. Its owner links it later
 * with "Link another email", which proves it.
 *
 * The links go through {@see CollaboratorAccountService::claimForUser()}, so
 * every guard on a link holds here too: an invited or trashed collaborator
 * is not linked, a collaborator another account holds stays theirs, and the
 * org's link lock is taken. It never throws, since the account already
 * exists and a failed link must not cost the person their registration.
 *
 * Only AuthService raises the event, and AuthService runs only on Siren
 * Cloud, so WordPress never builds this listener. WordPress users are mapped
 * by {@see MapUserToCollaborator}.
 *
 * @implements CanHandle<AccountCreatedWithConfirmedAddress>
 */
class LinkCollaboratorsOfConfirmedAccount implements CanHandle
{
    public function __construct(protected CollaboratorAccountService $accounts)
    {
    }

    public function handle(Event $event): void
    {
        $this->accounts->claimForUser($event->getUserId(), $event->getEmail());
    }
}
