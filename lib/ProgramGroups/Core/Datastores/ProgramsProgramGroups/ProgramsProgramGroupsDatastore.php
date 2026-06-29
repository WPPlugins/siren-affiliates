<?php

namespace Siren\ProgramGroups\Core\Datastores\ProgramsProgramGroups;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Programs\Core\Datastores\Program\Interfaces\ProgramDatastore;
use Siren\Programs\Core\Models\Program;
use Siren\ProgramGroups\Core\Datastores\ProgramGroup\Interfaces\ProgramGroupDatastore;
use Siren\ProgramGroups\Core\Datastores\ProgramsProgramGroups\Interfaces\ProgramsProgramGroupsDatastoreHandler;
use Siren\ProgramGroups\Core\Datastores\ProgramsProgramGroups\Interfaces\ProgramsProgramGroupsDatastore as BaseProgramsProgramGroupsDatastore;
use Siren\ProgramGroups\Core\Models\ProgramGroup;

class ProgramsProgramGroupsDatastore implements BaseProgramsProgramGroupsDatastore
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;
    protected ProgramDatastore $programs;
    protected ProgramGroupDatastore $programGroups;

    public function __construct(
        ProgramsProgramGroupsDatastoreHandler $datastoreHandler,
        ProgramDatastore $programs,
        ProgramGroupDatastore $programGroups
    )
    {
        $this->datastoreHandler = $datastoreHandler;
        $this->programs = $programs;
        $this->programGroups = $programGroups;
    }

    /**
     * @inheritDoc
     */
    public function getProgramsForGroup(int $groupId): array
    {
        $relationships = $this->andWhere([
            ['column' => 'groupId', 'operator' => '=', 'value' => $groupId]
        ]);

        $programIds = [];
        foreach ($relationships as $relationship) {
            $programIds[] = $relationship->getProgramId();
        }

        if (empty($programIds)) {
            return [];
        }

        return iterator_to_array($this->programs->andWhere([
            ['column' => 'id', 'operator' => 'IN', 'value' => $programIds]
        ]));
    }

    /**
     * @inheritDoc
     */
    public function getProgramGroupForProgram(int $programId): ?ProgramGroup
    {
        try {
            $relationships = $this->andWhere([
                ['column' => 'programId', 'operator' => '=', 'value' => $programId]
            ]);

            if (empty($relationships)) {
                return null;
            }

            $relationship = $relationships[0];
            return $this->programGroups->find($relationship->getGroupId());
        } catch (RecordNotFoundException $e) {
            return null;
        } catch (DatastoreErrorException $e) {
            return null;
        }
    }
}
