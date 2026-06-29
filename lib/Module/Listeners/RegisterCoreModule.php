<?php

namespace Siren\Module\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Module\Core\Events\ModuleRegistryInitiated;
use Siren\Module\Models\CoreModule;

/**
 * Registers the 'core' module for path resolution.
 *
 * The core module enables path resolution for core::* paths such as
 * core::public/components/column used by the component system.
 *
 * @extends CanHandle<ModuleRegistryInitiated>
 * @see CoreModule
 * @see ModuleRegistryInitiated
 */
class RegisterCoreModule implements CanHandle
{
    /**
     * Handles the ModuleRegistryInitiated event by registering the core module.
     *
     * @param ModuleRegistryInitiated $event
     * @return void
     */
    public function handle(Event $event): void
    {
        $event->addModule(CoreModule::class);
    }
}
