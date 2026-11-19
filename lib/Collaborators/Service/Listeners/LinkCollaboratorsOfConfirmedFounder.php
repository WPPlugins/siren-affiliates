<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Logger\Enums\LoggerLevel;
use Siren\Vendor\PHPNomad\Logger\Interfaces\LoggerStrategy;
use Siren\Collaborators\Service\Services\CollaboratorAccountService;
use Siren\Users\Core\Datastores\User\Interfaces\UserDatastore;
use Siren\Users\Core\Events\EmailAddressConfirmed;
use Siren\Users\Core\Models\User;

/**
 * Links every collaborator under a founder's address, in every org, once the
 * founder proves that address after starting without confirming it, and the
 * proof shows the person who read the mail is the person who holds the
 * account.
 *
 * Whoever reads mail at the address proves it, the way an invitation's token
 * proves it (Alex's ruling, 2026-11-11). The link goes to the account, so the
 * person who proved the mailbox must be the person who holds the account.
 * {@see EmailAddressConfirmed} says what closed the window, and only two
 * proofs tie the two together ({@see \Siren\Users\Core\Enums\ConfirmationProof}):
 *
 *  - Code. The founder typed the emailed code under the confirmation token
 *    their own sign-in or session was given, and that code confirmed the
 *    address.
 *  - LinkSignIn. A founder with no password opened the emailed link, its code
 *    confirmed the address, and the link signed them in after every earlier
 *    session ended.
 *
 * Every other close links nothing: a password sign-in, a refresh or the sweep
 * that finds the address confirmed, and a code typed after the address was
 * already confirmed. For a founder with a password the link confirms on
 * arrival and signs nobody in, so a mail scanner, or the owner of an address
 * someone else signed up with, can confirm it while a stranger holds the
 * password. That founder links with "Link another email", which sends a fresh
 * single-use link to the address and links only for the account signed in
 * when it is opened.
 *
 * The event names the account, not the address, so this reads the account's
 * own address by its id. Nothing can move the address between the
 * confirmation and this read: the window is closed before the event is
 * raised, and an address the authority holds as confirmed never moves.
 *
 * The links go through {@see CollaboratorAccountService::claimForUser()}, as
 * {@see LinkCollaboratorsOfConfirmedAccount} does for an account made with a
 * proved address, so every guard on a link holds here too: an invited or
 * trashed collaborator is not linked, a collaborator another account holds
 * stays theirs, an account keeps the collaborator it already holds in an org,
 * and the org's link lock is taken. A link made before, such as through "Link
 * another email", is found and left as it is.
 *
 * It never throws, because the person has just confirmed and a failed link
 * must not cost them that. An account it cannot read is logged with the
 * account's id, and nothing is linked. Nothing retries a failed link in the
 * background. Both proofs that link leave the founder signed in, and "Link
 * another email" for their own address runs the same claim under the same
 * guards, links whatever failed here, leaves what linked as it is, and tells
 * the person signed in which orgs it could not link.
 *
 * Only AuthService and the unconfirmed account sweep raise the event, and
 * both run only on Siren Cloud, so WordPress never builds this listener.
 *
 * @implements CanHandle<EmailAddressConfirmed>
 */
class LinkCollaboratorsOfConfirmedFounder implements CanHandle
{
    public function __construct(
        protected CollaboratorAccountService $accounts,
        protected UserDatastore $users,
        protected LoggerStrategy $logger
    ) {
    }

    /**
     * @param EmailAddressConfirmed $event
     */
    public function handle(Event $event): void
    {
        if (!$event->provesTheAccountHolder()) {
            return;
        }

        $userId = $event->getUserId();

        try {
            $user = $this->users->find($userId);
        } catch (\Throwable $e) {
            $this->logger->logException(
                $e instanceof \Exception ? $e : new \Exception($e->getMessage(), (int) $e->getCode(), $e),
                'A founder who confirmed their address could not be read, so no collaborator was linked.',
                ['userId' => $userId],
                LoggerLevel::Error
            );

            return;
        }

        if (!$user instanceof User) {
            $this->logger->error(
                'A founder who confirmed their address could not be read, so no collaborator was linked.',
                ['userId' => $userId]
            );

            return;
        }

        $this->accounts->claimForUser($user->getId(), $user->getEmail());
    }
}
