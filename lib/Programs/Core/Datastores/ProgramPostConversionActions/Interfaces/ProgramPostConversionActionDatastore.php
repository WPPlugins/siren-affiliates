<?php

namespace Siren\Programs\Core\Datastores\ProgramPostConversionActions\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Programs\Core\Models\ProgramPostConversionAction;

interface ProgramPostConversionActionDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * @return ProgramPostConversionAction[] Actions bound to the given program.
     * @throws DatastoreErrorException
     */
    public function getActionsForProgram(int $programId): array;
}
