<?php

namespace Siren\Programs\Core\Datastores\ProgramEngagementTypes;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastore as BaseProgramEngagementTypeDatastore;
use Siren\Programs\Core\Datastores\ProgramEngagementTypes\Interfaces\ProgramEngagementTypeDatastoreHandler;
use Siren\Programs\Core\Models\ProgramEngagementType;

class ProgramEngagementTypeDatastore implements BaseProgramEngagementTypeDatastore
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    /**
     * @var ProgramEngagementTypeDatastoreHandler
     */
    protected Datastore $datastoreHandler;

    public function __construct(
        ProgramEngagementTypeDatastoreHandler $datastoreHandler
    )
    {
        $this->datastoreHandler = $datastoreHandler;
    }

    /**
     * @inheritDoc
     */
    public function getEngagementTypeForProgram(int $programId, string $engagementType): ProgramEngagementType
    {
        return $this->datastoreHandler->getEngagementTypeForProgram($programId, $engagementType);
    }

    public function getProgramEngagementTypes(int $programId): array
    {
        return $this->datastoreHandler->getProgramEngagementTypes($programId);
    }
}