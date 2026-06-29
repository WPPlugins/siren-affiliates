<?php

namespace Siren\Collaborators\Core\Services;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Di\Interfaces\InstanceProvider;
use Siren\Vendor\PHPNomad\Events\Interfaces\EventStrategy;
use Siren\Collaborators\Core\Events\GroupSorterStorageRegistryInitiated;
use Siren\Collaborators\Core\Registries\GroupSorterRegistry;
use Siren\ProgramGroups\Core\Interfaces\ProgramSorterStrategy;
use Siren\ProgramGroups\Core\Datastores\ProgramGroup\ProgramGroupDatastore;
use Siren\ProgramGroups\Core\Models\ProgramGroup;

class GroupSorterStorageService
{
    /**
     * @var true
     */
    protected bool $registryInitiated = false;
    protected EventStrategy $events;
    protected GroupSorterRegistry $registry;
    protected ProgramGroupDatastore $programGroups;
    protected InstanceProvider $instanceProvider;

    public function __construct(EventStrategy $events, ProgramGroupDatastore $programGroups, GroupSorterRegistry $registry, InstanceProvider $instanceProvider)
    {
        $this->instanceProvider = $instanceProvider;
        $this->events = $events;
        $this->registry = $registry;
        $this->programGroups = $programGroups;
    }

    /**
     * @return $this
     */
    private function initRegistry()
    {
        if (!$this->registryInitiated) {
            $this->events->broadcast(new GroupSorterStorageRegistryInitiated($this->registry, $this->instanceProvider));
            $this->registryInitiated = true;
        }

        return $this;
    }

    /**
     * Retrieves a program sorter strategy from the registry by its identifier.
     *
     * @param string $id The unique identifier of the sorter strategy to retrieve.
     * @return ProgramSorterStrategy|null The sorter strategy if found, null otherwise.
     */
    public function get(string $id): ?ProgramSorterStrategy
    {
        $instance = $this->initRegistry()->registry->get($id);

        if ($instance instanceof ProgramSorterStrategy) {
            return $instance;
        }

        return null;
    }

    /**
     * Retrieves the program sorter strategy associated with the specified program group, or null if the group is not found.
     *
     * @param int $groupId The unique identifier of the program group.
     * @return ProgramSorterStrategy|null The sorter strategy for the group, or null if the group does not exist.
     * @see GroupSorterStorageService::get()
     * @see GroupSorterStorageService::getSorters()
     */
    public function getSorterForGroup(int $groupId): ?ProgramSorterStrategy
    {
        try {
            /** @var ProgramGroup $group */
            $group = $this->programGroups->find($groupId);
            return $this->initRegistry()->registry->get($group->getSorter());
        } catch (RecordNotFoundException $exception) {
            return null;
        }
    }

    /**
     * Retrieves all registered program sorter strategies from the registry.
     *
     * @return ProgramSorterStrategy[] An array of all registered program sorter strategy instances.
     * @see GroupSorterRegistry
     */
    public function getSorters(): array
    {
        return $this->initRegistry()->registry->getAll();
    }
}