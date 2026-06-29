<?php
namespace Siren\Obligations\Core\Datastores\Obligation;

use Siren\Vendor\PHPNomad\Datastore\Exceptions\RecordNotFoundException;
use Siren\Vendor\PHPNomad\Datastore\Exceptions\DatastoreErrorException;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\JunctionHandler;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Collaborators\Core\Datastores\Junction\CollaboratorsProgramsJunctionDataHandler;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastore as ObligationDatastoreInterface;
use Siren\Obligations\Core\Datastores\Obligation\Interfaces\ObligationDatastoreHandler;
use Siren\Obligations\Core\Models\Obligation;

class ObligationDatastore implements ObligationDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;
    protected JunctionHandler $junctionHandler;

    public function __construct(
        ObligationDatastoreHandler           $datastoreHandler,
        CollaboratorsProgramsJunctionDataHandler $junctionHandler
    )
    {
        $this->datastoreHandler = $datastoreHandler;
        $this->junctionHandler = $junctionHandler;
    }

    /**
     * @inheritDoc
     */
    public function getByConversionId(int $conversionId): Obligation
    {
        /** @var Obligation $result */
        $result = $this->datastoreHandler->findBy('conversionId',$conversionId);

        return $result;
    }
}