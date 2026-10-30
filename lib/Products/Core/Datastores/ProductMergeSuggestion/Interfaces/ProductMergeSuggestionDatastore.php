<?php

namespace Siren\Products\Core\Datastores\ProductMergeSuggestion\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Suggestions that two Siren products may be one, kept as {@see \Siren\StoreRecords\Core\Models\MergeSuggestion} rows.
 */
interface ProductMergeSuggestionDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
}
