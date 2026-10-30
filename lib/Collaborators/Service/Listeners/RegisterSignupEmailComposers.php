<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Service\Emails\CollaboratorApprovedEmail;
use Siren\Collaborators\Service\Emails\CollaboratorChangesApprovedEmail;
use Siren\Collaborators\Service\Emails\CollaboratorConfirmationEmail;
use Siren\Collaborators\Service\Emails\CollaboratorDeclinedEmail;
use Siren\Collaborators\Service\Emails\NewCollaboratorApprovalEmail;
use Siren\Collaborators\Service\Emails\ProgramChangeApprovalEmail;
use Siren\Jobs\Core\Events\EmailComposerRegistryInitiated;

/**
 * Registers the signup flow's emails with the email job, which renders and
 * sends them. Handles {@see EmailComposerRegistryInitiated}.
 *
 * @implements CanHandle<EmailComposerRegistryInitiated>
 */
class RegisterSignupEmailComposers implements CanHandle
{
    public function __construct(
        protected CollaboratorConfirmationEmail $confirmation,
        protected NewCollaboratorApprovalEmail $approval,
        protected ProgramChangeApprovalEmail $programChange,
        protected CollaboratorApprovedEmail $approved,
        protected CollaboratorDeclinedEmail $declined,
        protected CollaboratorChangesApprovedEmail $changesApproved
    ) {
    }

    public function handle(Event $event): void
    {
        $event->addComposer($this->confirmation);
        $event->addComposer($this->approval);
        $event->addComposer($this->programChange);
        $event->addComposer($this->approved);
        $event->addComposer($this->declined);
        $event->addComposer($this->changesApproved);
    }
}
