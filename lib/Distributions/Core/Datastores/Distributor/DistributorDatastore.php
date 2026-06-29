<?php

namespace Siren\Distributions\Core\Datastores\Distributor;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\JunctionContextProvider;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\JunctionHandler;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastoreHandler;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorDatastore as BaseDistributorDatastore;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorJunctionContextProvider;
use Siren\Distributions\Core\Datastores\Junction\CollaboratorsDistributorsJunctionDataHandler;
use Siren\Distributions\Core\Interfaces\CollaboratorsDistributorsDatastore;

class DistributorDatastore implements BaseDistributorDatastore
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;
    protected JunctionHandler $junctionHandler;
    protected JunctionContextProvider $contextProvider;
    protected CollaboratorsDistributorsDatastore $collaboratorsDistributors;

    public function __construct(
        DistributorDatastoreHandler        $datastoreHandler,
        CollaboratorsDistributorsJunctionDataHandler   $junctionHandler,
        DistributorJunctionContextProvider $contextProvider,
        CollaboratorsDistributorsDatastore $collaboratorsDistributors
    )
    {
        $this->datastoreHandler = $datastoreHandler;
        $this->junctionHandler = $junctionHandler;
        $this->contextProvider = $contextProvider;
        $this->collaboratorsDistributors = $collaboratorsDistributors;
    }

    /**
     * Deletes a distributor and its junction table entries.
     *
     * Removes collaborator-distributor associations before deleting
     * the distributor to satisfy foreign key constraints.
     *
     * @param int $id The distributor ID to delete.
     * @return void
     * @throws DatastoreErrorException
     */
    public function delete($id): void
    {
        $this->collaboratorsDistributors->deleteWhere([
            ['column' => 'distributorId', 'operator' => '=', 'value' => $id]
        ]);

        $this->datastoreHandler->delete($id);
    }

    /**
     * @inheritDoc
     */
    public function getCollaboratorDistributors(int $collaboratorId, int $limit = 10, int $offset = 0): array
    {
        return $this->junctionHandler->getModelsFromResource($this->contextProvider->getResource(), $collaboratorId, $limit, $offset);
    }

    /**
     * @inheritDoc
     */
    public function getCollaboratorCount(int $distributorId): int
    {
        return $this->junctionHandler->getCountFromResource($this->contextProvider->getResource(), $distributorId);
    }
}
