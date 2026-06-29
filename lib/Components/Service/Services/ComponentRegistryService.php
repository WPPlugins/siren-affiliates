<?php

namespace Siren\Components\Service\Services;

use Siren\Vendor\PHPNomad\Cache\Traits\WithInstanceCache;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Vendor\PHPNomad\Utils\Processors\ListFilter;
use Siren\Components\Core\Events\ComponentRegistryInitiated;
use Siren\Components\Core\Interfaces\Component;
use Siren\Components\Core\Interfaces\ComponentStorageService;
use Siren\Components\Service\Registries\ComponentRegistry;

class ComponentRegistryService implements ComponentStorageService
{
    use WithInstanceCache;

    public function __construct(
        protected ComponentRegistry $storage,
        protected EventStrategy $events,
        protected InstanceProvider $provider
    ) {}

    /**
     * Initializes the registry for a specific group and type.
     *
     * @param string $group
     * @param string $type
     * @return $this
     */
    protected function initRegistry(string $group, string $type): self
    {
        $key = "{$type}:{$group}";
        
        $this->getFromInstanceCache($key, function() use ($group, $type) {
            $this->events->broadcast(
                new ComponentRegistryInitiated(
                    $this->storage,
                    $this->provider,
                    $group,
                    $type
                )
            );
            return true;
        });

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function delete(string $id): void
    {
        $this->storage->delete($id);
    }

    /**
     * @inheritDoc
     */
    public function get(string $group, string $type, string $id): ?Component
    {
        $this->initRegistry($group, $type);
        
        $key = "{$type}:{$group}:{$id}";
        $instance = $this->storage->get($key);

        if ($instance instanceof Component) {
            return $instance;
        }

        return null;
    }

    /**
     * @inheritDoc
     */
    public function getComponents(string $group, string $type): array
    {
        $this->initRegistry($group, $type);

        $prefix = "{$type}:{$group}:";
        $allComponents = $this->storage->getAll();
        
        // Filter components by key prefix
        // We need to filter by array key, so we use array_filter directly
        return array_filter($allComponents, fn($key) => str_starts_with($key, $prefix), ARRAY_FILTER_USE_KEY);
    }
}
