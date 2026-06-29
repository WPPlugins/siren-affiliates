<?php
namespace Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Programs\Core\Models\ProgramEngagementType;

interface ProgramEngagementTypeDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * Retrieves the program engagement type configuration for a specific program and engagement type.
     *
     * @param int $programId The unique identifier of the program.
     * @param string $engagementType The engagement type identifier to retrieve.
     * @return ProgramEngagementType The program engagement type configuration.
     * @throws RecordNotFoundException If the program does not have the specified engagement type configured.
     * @throws DatastoreErrorException If a datastore operation error occurs.
     */
    public function getEngagementTypeForProgram(int $programId, string $engagementType): ProgramEngagementType;

    /**
     * @param int $programId
     * @return ProgramEngagementType[]
     * @throws DatastoreErrorException
     */
    public function getProgramEngagementTypes(int $programId): array;
}