<?php

namespace Siren\Distributions\Core\Datastores\Junction;

use Siren\Vendor\PHPNomad\Database\Traits\WithDatabaseJunctionHandler;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\JunctionHandler;
use Siren\Collaborators\Core\Datastores\Collaborator\Interfaces\CollaboratorJunctionContextProvider;
use Siren\Distributions\Core\Datastores\CollaboratorsDistributors\Interfaces\CollaboratorsDistributorsJunctionContextProvider;
use Siren\Distributions\Core\Datastores\Distributor\Interfaces\DistributorJunctionContextProvider;

class CollaboratorsDistributorsJunctionDataHandler implements JunctionHandler
{
    use WithDatabaseJunctionHandler;

    public function __construct(
        CollaboratorJunctionContextProvider $leftProvider,
        DistributorJunctionContextProvider $rightProvider,
        CollaboratorsDistributorsJunctionContextProvider $middleProvider
    )
    {
        $this->leftProvider = $leftProvider;
        $this->rightProvider = $rightProvider;
        $this->middleProvider = $middleProvider;
    }
}
