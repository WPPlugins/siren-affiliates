<?php

namespace Siren\Module\Core\Events;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Module\Core\Interfaces\Module;
use Siren\Module\Core\Registries\ModuleRegistry;

class ModuleRegistryInitiated implements Event
{
    protected ModuleRegistry $registry;
    protected InstanceProvider $provider;

    public function __construct(ModuleRegistry $registry, InstanceProvider $provider)
    {
        $this->registry = $registry;
        $this->provider = $provider;
    }

    /**
     * Registers a module in the module registry.
     *
     * @param class-string<Module> $module The fully qualified class name of the module to register.
     * @return void
     * @see ModuleRegistry::set()
     */
    public function addModule(string $module): void
    {
        $this->registry->set($module::getId(), fn() => $this->provider->get($module));
    }

    public static function getId(): string
    {
        return 'module_registry_initiated';
    }
}
