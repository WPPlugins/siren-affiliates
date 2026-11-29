<?php

namespace Siren\Collaborators\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Events\MembershipKindRegistryInitiated;
use Siren\Collaborators\Service\Services\ProgramMembershipKind;

/**
 * Registers programs as a kind of place the membership ledger reaches. Every edition has programs.
 *
 * @implements CanHandle<MembershipKindRegistryInitiated>
 */
class RegisterProgramMembershipKind implements CanHandle
{
    public function __construct(private readonly ProgramMembershipKind $kind)
    {
    }

    public function handle(Event $event): void
    {
        $event->addKind($this->kind);
    }
}
