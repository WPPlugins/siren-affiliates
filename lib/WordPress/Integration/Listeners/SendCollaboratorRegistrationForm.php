<?php

namespace Siren\WordPress\Integration\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Events\CollaboratorAccountReady;
use Siren\WordPress\Core\Services\WordPressCollaboratorService;

/**
 * @extends CanHandle<CollaboratorAccountReady>
 */
class SendCollaboratorRegistrationForm implements CanHandle
{
    protected WordPressCollaboratorService $collaboratorService;

    public function __construct(WordPressCollaboratorService $collaboratorService)
    {
        $this->collaboratorService = $collaboratorService;
    }

    /**
     * @inheritDoc
     */
    public function handle(Event $event): void
    {
        if($event instanceof CollaboratorAccountReady){
            $collaborator = $event->getCollaborator();

            $this->collaboratorService->sendRegistration($collaborator->getId());
        }
    }
}