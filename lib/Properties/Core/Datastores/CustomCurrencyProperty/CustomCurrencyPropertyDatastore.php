<?php

namespace Siren\Properties\Core\Datastores\CustomCurrencyProperty;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Properties\Core\Datastores\CustomCurrencyProperty\Interfaces\CustomCurrencyPropertyDatastore as CustomCurrencyPropertyDatastoreInterface;
use Siren\Properties\Core\Datastores\CustomCurrencyProperty\Interfaces\CustomCurrencyPropertyDatastoreHandler;

class CustomCurrencyPropertyDatastore implements CustomCurrencyPropertyDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(CustomCurrencyPropertyDatastoreHandler $datastoreHandler)
    {
        $this->datastoreHandler = $datastoreHandler;
    }
}
