<?php

namespace Siren\Distributions\Core\Datastores\CollaboratorsDistributors;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\JunctionContextProvider;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\JunctionHandler;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Distributions\Core\Datastores\CollaboratorsDistributors\Interfaces\CollaboratorsDistributorsDatastoreHandler;
use Siren\Distributions\Core\Datastores\CollaboratorsDistributors\Interfaces\CollaboratorsDistributorsJunctionContextProvider;
use Siren\Distributions\Core\Datastores\Junction\CollaboratorsDistributorsJunctionDataHandler;
use Siren\Distributions\Core\Interfaces\CollaboratorsDistributorsDatastore as BaseCollaboratorsDistributorsDatastore;

class CollaboratorsDistributorsDatastore implements BaseCollaboratorsDistributorsDatastore
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;

    protected Datastore $datastoreHandler;
    protected JunctionHandler $junctionHandler;
    protected JunctionContextProvider $contextProvider;

    public function __construct(
        CollaboratorsDistributorsDatastoreHandler      $datastoreHandler,
        CollaboratorsDistributorsJunctionDataHandler     $junctionHandler,
        CollaboratorsDistributorsJunctionContextProvider $contextProvider
    )
    {
        $this->datastoreHandler = $datastoreHandler;
        $this->junctionHandler = $junctionHandler;
        $this->contextProvider = $contextProvider;
    }

    public function bind(int $collaboratorId, int $distributorId): void
    {
        $this->datastoreHandler->bind($collaboratorId, $distributorId);
    }

    public function bindManyDistributorIds(int $collaboratorId, int ...$distributorIds): void
    {
        $this->datastoreHandler->bindManyDistributorIds($collaboratorId, ...$distributorIds);
    }

    public function bindManyCollaboratorIds(int $distributorId, int ...$collaboratorIds): void
    {
        $this->datastoreHandler->bindManyCollaboratorIds($distributorId, ...$collaboratorIds);
    }
}
