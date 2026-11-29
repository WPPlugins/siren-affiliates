<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Events\MembershipListRegistryInitiated;
use Siren\Collaborators\Service\Services\ProgramMembershipList;

/**
 * Registers the `programs` list a collaborator create or update takes. Every edition has programs.
 *
 * @implements CanHandle<MembershipListRegistryInitiated>
 */
class RegisterProgramMembershipList implements CanHandle
{
    public function __construct(private readonly ProgramMembershipList $list)
    {
    }

    public function handle(Event $event): void
    {
        $event->addList($this->list);
    }
}
