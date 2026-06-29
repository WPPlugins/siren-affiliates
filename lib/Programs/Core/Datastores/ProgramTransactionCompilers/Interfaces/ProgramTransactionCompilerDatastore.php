<?php
namespace Siren\Programs\Core\Datastores\ProgramTransactionCompilers\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;
use Siren\Programs\Core\Models\ProgramTransactionCompiler;

interface ProgramTransactionCompilerDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
    /**
     * @param int $programId
     * @return ProgramTransactionCompiler[]
     * @throws DatastoreErrorException
     */
    public function getProgramTransactionCompilers(int $programId): array;
}