<?php

namespace Siren\Programs\Core\Datastores\ProgramTransactionCompilers;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\Interfaces\ProgramTransactionCompilerDatastore as BaseProgramTransactionCompilerDatastore;
use Siren\Programs\Core\Datastores\ProgramTransactionCompilers\Interfaces\ProgramTransactionCompilerDatastoreHandler;
use Siren\Programs\Core\Models\ProgramTransactionCompiler;

class ProgramTransactionCompilerDatastore implements BaseProgramTransactionCompilerDatastore
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    /**
     * @var ProgramTransactionCompilerDatastoreHandler
     */
    protected Datastore $datastoreHandler;

    public function __construct(
        ProgramTransactionCompilerDatastoreHandler $datastoreHandler
    )
    {
        $this->datastoreHandler = $datastoreHandler;
    }

    public function getProgramTransactionCompilers(int $programId): array
    {
        return $this->datastoreHandler->getProgramTransactionCompilers($programId);
    }
}