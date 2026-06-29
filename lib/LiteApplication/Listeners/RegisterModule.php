<?php

namespace Siren\LiteApplication\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\LiteApplication\Models\LiteModule;
use Siren\Module\Core\Events\ModuleRegistryInitiated;

/**
 * @extends CanHandle<ModuleRegistryInitiated>
 */
class RegisterModule implements CanHandle
{

    public function handle(Event $event): void
    {
        $event->addModule(LiteModule::class);
    }
}