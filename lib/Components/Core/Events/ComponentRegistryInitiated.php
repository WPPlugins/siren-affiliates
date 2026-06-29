<?php

namespace Siren\Components\Core\Events;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Components\Core\Interfaces\Component;
use Siren\Components\Service\Registries\ComponentRegistry;

class ComponentRegistryInitiated implements Event
{
    public function __construct(
        protected ComponentRegistry $registry,
        protected InstanceProvider $provider,
        protected string $group,
        protected string $type
    ) {}

    /**
     * Gets the group being loaded.
     *
     * @return string
     */
    public function getGroup(): string
    {
        return $this->group;
    }

    /**
     * Gets the type being loaded.
     *
     * @return string
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Deletes a component from the registry.
     *
     * @param string $id
     * @return void
     */
    public function deleteComponent(string $id): void
    {
        $key = $this->generateKey($id);
        $this->registry->delete($key);
    }

    /**
     * Registers a component instance in the registry.
     *
     * @param Component $component
     * @return void
     */
    public function addComponent(Component $component): void
    {
        $key = $this->generateKey($component->getId());
        $this->registry->set($key, fn() => $component);
    }

    /**
     * Registers a component class in the registry, making it available for dependency injection.
     *
     * @param class-string<Component> $componentClass The fully qualified class name of the component to register.
     * @return void
     */
    public function addComponentClass(string $componentClass): void
    {
        $key = $this->generateKey($componentClass::getId());
        $this->registry->set($key, fn() => $this->provider->get($componentClass));
    }

    /**
     * Generates a unique key for a component.
     *
     * @param string $id
     * @return string
     */
    protected function generateKey(string $id): string
    {
        return "{$this->type}:{$this->group}:{$id}";
    }

    public static function getId(): string
    {
        return 'component_registry_initiated';
    }
}
