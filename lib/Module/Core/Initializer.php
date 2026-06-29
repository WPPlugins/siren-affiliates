<?php

namespace Siren\Module\Core;

use Siren\Vendor\PHPNomad\Events\Interfaces\HasListeners;
use Siren\Module\Core\Events\ModuleRegistryInitiated;
use Siren\Module\Listeners\RegisterCoreModule;

/**
 * Initializer for the Module system.
 *
 * Registers core module listeners and bindings.
 */
class Initializer implements HasListeners
{
    /**
     * @inheritDoc
     */
    public function getListeners(): array
    {
        return [
            ModuleRegistryInitiated::class => [
                RegisterCoreModule::class
            ]
        ];
    }
}
