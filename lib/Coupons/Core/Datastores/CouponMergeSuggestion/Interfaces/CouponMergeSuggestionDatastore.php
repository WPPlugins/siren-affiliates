<?php

namespace Siren\Coupons\Core\Datastores\CouponMergeSuggestion\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

/**
 * Suggestions that two Siren coupons may be one, kept as {@see \Siren\StoreRecords\Core\Models\MergeSuggestion} rows.
 */
interface CouponMergeSuggestionDatastore extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
}
