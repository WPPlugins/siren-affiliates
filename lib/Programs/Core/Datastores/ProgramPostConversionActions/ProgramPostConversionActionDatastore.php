<?php

namespace Siren\Programs\Core\Datastores\ProgramPostConversionActions;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Programs\Core\Datastores\ProgramPostConversionActions\Interfaces\ProgramPostConversionActionDatastore as BaseProgramPostConversionActionDatastore;
use Siren\Programs\Core\Datastores\ProgramPostConversionActions\Interfaces\ProgramPostConversionActionDatastoreHandler;

class ProgramPostConversionActionDatastore implements BaseProgramPostConversionActionDatastore
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    /**
     * @var ProgramPostConversionActionDatastoreHandler
     */
    protected Datastore $datastoreHandler;

    public function __construct(ProgramPostConversionActionDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }

    public function getActionsForProgram(int $programId): array
    {
        return $this->datastoreHandler->getActionsForProgram($programId);
    }
}
