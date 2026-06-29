<?php

namespace Siren\Module\Core\Services;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Module\Core\Events\ModuleRegistryInitiated;
use Siren\Module\Core\Interfaces\Module;
use Siren\Module\Core\Registries\ModuleRegistry;

class ModuleProviderService
{
    protected bool $ran = false;

    public function __construct(protected EventStrategy $events, protected InstanceProvider $provider, protected ModuleRegistry $storage)
    {
    }

    /**
     * Initializes the registry.
     * @return $this
     */
    private function initRegistry()
    {
        if (!$this->ran) {
            $this->events->broadcast(new ModuleRegistryInitiated($this->storage, $this->provider));
            $this->ran = true;
        }

        return $this;
    }

    /**
     * Retrieves a module from the registry by its unique key.
     *
     * @param string $key The unique identifier of the module to retrieve.
     * @return Module|null The module instance if found, null otherwise.
     * @see ModuleRegistry
     * @see ModuleRegistryInitiated
     */
    public function getModule(string $key): ?Module
    {
        $instance = $this->initRegistry()->storage->get($key);

        if ($instance instanceof Module) {
            return $instance;
        }

        return null;
    }
}