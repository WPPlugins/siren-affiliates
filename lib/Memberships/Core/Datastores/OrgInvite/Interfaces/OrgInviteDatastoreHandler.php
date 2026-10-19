<?php

namespace Siren\Memberships\Core\Datastores\OrgInvite\Interfaces;

use Siren\Vendor\PHPNomad\Datastore\Interfaces\Datastore;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasCounts;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasPrimaryKey;
use Siren\Vendor\PHPNomad\Datastore\Interfaces\DatastoreHasWhere;

interface OrgInviteDatastoreHandler extends Datastore, DatastoreHasWhere, DatastoreHasCounts, DatastoreHasPrimaryKey
{
}
