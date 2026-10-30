<?php

namespace Siren\Products\Core\Datastores\ProductMergeSuggestion;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreCountDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastorePrimaryKeyDecorator;
use Siren\Vendor\PHPNomad\Datastore\Traits\WithDatastoreWhereDecorator;
use Siren\Products\Core\Datastores\ProductMergeSuggestion\Interfaces\ProductMergeSuggestionDatastore as ProductMergeSuggestionDatastoreInterface;
use Siren\Products\Core\Datastores\ProductMergeSuggestion\Interfaces\ProductMergeSuggestionDatastoreHandler;

class ProductMergeSuggestionDatastore implements ProductMergeSuggestionDatastoreInterface
{
    use WithDatastoreDecorator;
    use WithDatastoreWhereDecorator;
    use WithDatastoreCountDecorator;
    use WithDatastorePrimaryKeyDecorator;

    protected Datastore $datastoreHandler;

    public function __construct(
        ProductMergeSuggestionDatastoreHandler $datastoreHandler
    ) {
        $this->datastoreHandler = $datastoreHandler;
    }
}
