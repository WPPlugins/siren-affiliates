<?php

namespace Siren\Mappings\Database\Service\Datastores\Mapping;

use Siren\Mappings\Core\Datastores\Mapping\Interfaces\SiteMappingDatastore;
use Siren\Mappings\Core\Datastores\Mapping\MappingDatastore;

/**
 * The mapping datastore, bound to the site's own table by its concrete
 * database handler, so no rebinding of the handler interface moves it.
 */
class SiteTableMappingDatastore extends MappingDatastore implements SiteMappingDatastore
{
    public function __construct(MappingDatabaseDatastoreHandler $datastoreHandler)
    {
        parent::__construct($datastoreHandler);
    }
}
