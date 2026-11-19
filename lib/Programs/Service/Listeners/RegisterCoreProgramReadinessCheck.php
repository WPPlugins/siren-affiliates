<?php

namespace Siren\Programs\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Programs\Core\Events\ProgramReadinessCheckRegistryInitiated;
use Siren\Programs\Service\Services\CoreProgramReadinessCheck;

/**
 * Adds CoreProgramReadinessCheck, the rules every edition shares, to the
 * program readiness check.
 *
 * @implements CanHandle<ProgramReadinessCheckRegistryInitiated>
 */
class RegisterCoreProgramReadinessCheck implements CanHandle
{
    public function handle(Event $event): void
    {
        $event->addCheck(CoreProgramReadinessCheck::class);
    }
}
