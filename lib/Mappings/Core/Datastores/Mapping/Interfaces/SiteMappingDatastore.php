<?php

namespace Siren\Mappings\Core\Datastores\Mapping\Interfaces;

/**
 * Links this site keeps for its own bookkeeping, always in its own table.
 *
 * Most links are Siren records, and on a site that reads its records from
 * Siren Cloud they live in Cloud. A few only describe this site, such as the
 * marks that say a North Commerce order's sale was already forwarded to
 * Cloud. Those stay in the site's table on every site, whichever handler
 * the general mapping datastore uses.
 */
interface SiteMappingDatastore extends MappingDatastore
{
}
