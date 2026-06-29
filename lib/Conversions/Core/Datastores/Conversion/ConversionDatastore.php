<?php
namespace Siren\Conversions\Core\Datastores\Conversion;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastore as ConversionDatastoreInterface;
use Siren\Conversions\Core\Datastores\Conversion\Interfaces\ConversionDatastoreHandler;

class ConversionDatastore implements ConversionDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(
        ConversionDatastoreHandler $datastoreHandler
    )
    {
        $this->datastoreHandler = $datastoreHandler;
    }
}