<?php

namespace Siren\ProgramGroups\Core\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\ProgramGroups\Core\Events\ProgramGroupResolverRegistryInitiated;
use Siren\ProgramGroups\Core\Models\ProgramGroup;

class RegisterCoreProgramGroupResolvers implements CanHandle
{
    /**
     * Registers core program group field resolvers for basic program group data.
     *
     * Adds resolvers to the ProgramGroupResolverRegistryInitiated event for all core ProgramGroup fields
     * including id, name, description, and sorter.
     *
     * @param ProgramGroupResolverRegistryInitiated $event The registry event to add resolvers to
     * @return void
     */
    public function handle(Event $event): void
    {
        $coreFields = [
            'id' => fn(ProgramGroup $group) => $group->getId(),
            'name' => fn(ProgramGroup $group) => $group->getName(),
            'description' => fn(ProgramGroup $group) => $group->getDescription(),
            'sorter' => fn(ProgramGroup $group) => $group->getSorter(),
        ];

        foreach ($coreFields as $coreField => $getter) {
            $event->addResolver($coreField, $getter);
        }
    }
}
