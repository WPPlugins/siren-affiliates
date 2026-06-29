<?php

namespace Siren\ProgramGroups\Core\Datastores\ProgramsProgramGroups\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Programs\Core\Models\Program;
use Siren\ProgramGroups\Core\Models\ProgramGroup;

interface ProgramsProgramGroupsDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Get all programs for a specific group.
     *
     * @param int $groupId
     * @return Program[]
     * @throws DatastoreErrorException
     */
    public function getProgramsForGroup(int $groupId): array;

    /**
     * Get the program group for a specific program.
     *
     * @param int $programId
     * @return ProgramGroup|null Returns null if program is not in a group
     * @throws DatastoreErrorException
     */
    public function getProgramGroupForProgram(int $programId): ?ProgramGroup;
}
