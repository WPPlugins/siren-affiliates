<?php
namespace Siren\Opportunities\Core\Datastores\Opportunity;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\JunctionHandler;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Collaborators\Core\Datastores\Junction\CollaboratorsProgramsJunctionDataHandler;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastore as OpportunityDatastoreInterface;
use Siren\Opportunities\Core\Datastores\Opportunity\Interfaces\OpportunityDatastoreHandler;

class OpportunityDatastore implements OpportunityDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;
    protected JunctionHandler $junctionHandler;

    public function __construct(
        OpportunityDatastoreHandler           $datastoreHandler,
        CollaboratorsProgramsJunctionDataHandler $junctionHandler
    )
    {
        $this->datastoreHandler = $datastoreHandler;
        $this->junctionHandler = $junctionHandler;
    }
}