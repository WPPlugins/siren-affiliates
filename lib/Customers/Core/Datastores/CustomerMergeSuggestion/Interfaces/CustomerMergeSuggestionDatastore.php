<?php

namespace Siren\Customers\Core\Datastores\CustomerMergeSuggestion\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Suggestions that two Siren customers may be one, kept as {@see \Siren\StoreRecords\Core\Models\MergeSuggestion} rows.
 */
interface CustomerMergeSuggestionDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
}
