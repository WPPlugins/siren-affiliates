<?php

namespace Siren\ProgramGroups\Service\Listeners;

use Siren\Vendor\PHPNomad\Events\Interfaces\CanHandle;
use Siren\Vendor\PHPNomad\Events\Interfaces\Event;
use Siren\Vendor\PHPNomad\Utils\Helpers\Arr;
use Siren\Programs\Core\Models\Program;
use Siren\ProgramGroups\Core\Datastores\ProgramsProgramGroups\Interfaces\ProgramsProgramGroupsDatastore;
use Siren\ProgramGroups\Core\Events\ProgramGroupResolverRegistryInitiated;
use Siren\ProgramGroups\Core\Models\ProgramGroup;

class RegisterExtendedProgramGroupResolvers implements CanHandle
{
    protected ProgramsProgramGroupsDatastore $programsProgramGroupsDatastore;

    public function __construct(ProgramsProgramGroupsDatastore $programsProgramGroupsDatastore)
    {
        $this->programsProgramGroupsDatastore = $programsProgramGroupsDatastore;
    }

    /**
     * Registers extended program group field resolvers for related data.
     *
     * Adds resolvers for:
     * - programIds: Array of program IDs assigned to this group
     * - programs: Full program data for programs in this group
     *
     * @param ProgramGroupResolverRegistryInitiated $event The registry event to add resolvers to
     * @return void
     */
    public function handle(Event $event): void
    {
        $event->addResolver('programIds', function (ProgramGroup $group) {
            $programs = $this->programsProgramGroupsDatastore->getProgramsForGroup($group->getId());

            return Arr::pluck($programs, 'id');
        });

        $event->addResolver('programs', function (ProgramGroup $group) {
            $programs = $this->programsProgramGroupsDatastore->getProgramsForGroup($group->getId());

            return array_map(fn(Program $program) => [
                'id' => $program->getId(),
                'name' => $program->getName(),
                'status' => $program->getStatus(),
            ], $programs);
        });
    }
}
