<?php

namespace Siren\Collaborators\Core\Events;

use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Collaborators\Core\Registries\GroupSorterRegistry;
use Siren\ProgramGroups\Core\Interfaces\ProgramSorterStrategy;

class GroupSorterStorageRegistryInitiated implements Event
{
    protected InstanceProvider $provider;
    protected GroupSorterRegistry $registry;

    public function __construct(GroupSorterRegistry $registry, InstanceProvider $instanceProvider)
    {
        $this->provider = $instanceProvider;
        $this->registry = $registry;
    }

    public function deleteSorter(string $id)
    {
        $this->registry->delete($id);
    }

    /**
     * Registers a program sorter strategy in the group sorter registry.
     *
     * @param class-string<ProgramSorterStrategy> $sorterClass The fully qualified class name of the sorter strategy.
     * @return void
     * @see GroupSorterRegistry::set()
     */
    public function addSorter(string $sorterClass)
    {
        $this->registry->set($sorterClass::getId(), fn() => $this->provider->get($sorterClass));
    }

    public static function getId(): string
    {
        return 'group_sorter_storage_registry_initiated';
    }
}